<?php

namespace App\Livewire;

use App\Models\SupportChatAutomation;
use Livewire\Component;

class SupportChatAutomationManager extends Component
{
    public string $name = '';
    public string $trigger_type = 'ticket_created';
    public string $keyword = '';
    public string $response_text = '';
    public int $priority = 100;

    private function authorizeManager(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC']), 403);
    }

    public function mount(): void
    {
        $this->authorizeManager();
    }

    public function save(): void
    {
        $this->authorizeManager();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger_type' => ['required', 'in:ticket_created,first_customer_message,keyword'],
            'keyword' => ['nullable', 'string', 'max:120', 'required_if:trigger_type,keyword'],
            'response_text' => ['required', 'string', 'min:2', 'max:3000'],
            'priority' => ['required', 'integer', 'min:1', 'max:9999'],
        ]);

        SupportChatAutomation::query()->create([
            ...$data,
            'keyword' => $data['trigger_type'] === 'keyword' ? trim((string) $data['keyword']) : null,
            'active' => true,
            'created_by' => auth()->id(),
        ]);

        $this->reset(['name', 'keyword', 'response_text']);
        $this->trigger_type = 'ticket_created';
        $this->priority = 100;
        session()->flash('automation_message', 'Communication automation rule created.');
    }

    public function toggle(int $id): void
    {
        $this->authorizeManager();
        $rule = SupportChatAutomation::query()->findOrFail($id);
        $rule->update(['active' => ! $rule->active]);
    }

    public function delete(int $id): void
    {
        $this->authorizeManager();
        SupportChatAutomation::query()->findOrFail($id)->delete();
        session()->flash('automation_message', 'Communication automation rule removed.');
    }

    public function render()
    {
        $this->authorizeManager();

        return view('livewire.support-chat-automation-manager', [
            'rules' => SupportChatAutomation::query()
                ->withCount('runs')
                ->with('runs')
                ->orderBy('priority')
                ->orderBy('id')
                ->get(),
        ])->layout('layouts.app');
    }
}
