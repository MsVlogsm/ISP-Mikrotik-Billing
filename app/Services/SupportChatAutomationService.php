<?php

namespace App\Services;

use App\Events\SupportTicketMessageSent;
use App\Models\SupportChatAutomation;
use App\Models\SupportChatAutomationRun;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SupportChatAutomationService
{
    public function ticketCreated(SupportTicket $ticket): int
    {
        return $this->runRules($ticket, 'ticket_created', 'ticket-created:'.$ticket->id, '');
    }

    public function customerMessage(SupportTicket $ticket, SupportTicketMessage $message): int
    {
        if ($message->sender_type !== 'customer') {
            return 0;
        }

        $sent = 0;
        $previousCustomerMessages = SupportTicketMessage::query()
            ->where('support_ticket_id', $ticket->id)
            ->where('sender_type', 'customer')
            ->where('id', '<', $message->id)
            ->exists();

        if (! $previousCustomerMessages) {
            $sent += $this->runRules($ticket, 'first_customer_message', 'customer-message:'.$message->id, $message->message, $message);
        }

        $sent += $this->runRules($ticket, 'keyword', 'customer-message:'.$message->id, $message->message, $message);

        return $sent;
    }

    private function runRules(
        SupportTicket $ticket,
        string $triggerType,
        string $triggerKey,
        string $customerText,
        ?SupportTicketMessage $sourceMessage = null
    ): int {
        $rules = SupportChatAutomation::query()
            ->where('active', true)
            ->where('trigger_type', $triggerType)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $sent = 0;
        foreach ($rules as $rule) {
            if ($triggerType === 'keyword'
                && (! filled($rule->keyword)
                    || ! Str::contains(Str::lower($customerText), Str::lower((string) $rule->keyword)))) {
                continue;
            }

            try {
                $message = DB::transaction(function () use ($rule, $ticket, $triggerKey, $sourceMessage): ?SupportTicketMessage {
                    $run = SupportChatAutomationRun::query()->firstOrCreate([
                        'support_chat_automation_id' => $rule->id,
                        'trigger_key' => $triggerKey,
                    ], [
                        'support_ticket_id' => $ticket->id,
                        'support_ticket_message_id' => $sourceMessage?->id,
                        'status' => 'pending',
                    ]);

                    if (! $run->wasRecentlyCreated) {
                        return null;
                    }

                    $message = SupportTicketMessage::query()->create([
                        'support_ticket_id' => $ticket->id,
                        'sender_type' => 'system',
                        'sender_id' => 0,
                        'message' => trim($rule->response_text),
                    ]);

                    $run->update([
                        'support_ticket_message_id' => $message->id,
                        'status' => 'sent',
                    ]);

                    return $message;
                });

                if ($message) {
                    event(new SupportTicketMessageSent($message));
                    $sent++;
                }
            } catch (Throwable $exception) {
                report($exception);
                SupportChatAutomationRun::query()
                    ->where('support_chat_automation_id', $rule->id)
                    ->where('trigger_key', $triggerKey)
                    ->where('status', 'pending')
                    ->update(['status' => 'failed']);
            }
        }

        return $sent;
    }
}
