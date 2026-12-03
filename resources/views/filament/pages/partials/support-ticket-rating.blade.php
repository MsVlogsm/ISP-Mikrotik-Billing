@if(in_array($ticket->status, ['resolved', 'closed'], true))
    <section class="cp-relative cp-overflow-hidden cp-rounded-2xl cp-border cp-border-violet-200/70 dark:cp-border-violet-400/20 cp-bg-gradient-to-br cp-from-violet-50 cp-via-white cp-to-indigo-50 dark:cp-from-violet-950/30 dark:cp-via-slate-900/80 dark:cp-to-indigo-950/30 cp-p-4 cp-mt-3">
        <div class="cp-flex cp-flex-col sm:cp-flex-row sm:cp-items-center sm:cp-justify-between cp-gap-3">
            <div class="cp-min-w-0">
                <h4 class="cp-text-sm cp-font-extrabold cp-text-slate-900 dark:cp-text-white">Ticket Satisfaction Rating</h4>
                <p class="cp-text-xs cp-leading-relaxed cp-text-slate-600 dark:cp-text-slate-300 cp-mt-1">Rate the support experience after a ticket is closed to ensure high service standards.</p>
            </div>
            @if($ticket->satisfactionRating)
                <div class="cp-flex cp-items-center cp-gap-2 cp-shrink-0" aria-label="Rated {{ $ticket->satisfactionRating->rating }} out of 5">
                    <div class="cp-flex cp-items-center cp-gap-0.5">
                        @for($star = 1; $star <= 5; $star++)
                            <span class="cp-text-lg {{ $ticket->satisfactionRating->rating >= $star ? 'cp-text-amber-400' : 'cp-text-slate-300 dark:cp-text-slate-600' }}">★</span>
                        @endfor
                    </div>
                    <span class="cp-text-xs cp-font-bold cp-text-slate-700 dark:cp-text-slate-200">{{ $ticket->satisfactionRating->rating }}/5</span>
                </div>
            @elseif($ratingTicketId === $ticket->id)
                <form wire:submit="submitTicketRating" class="cp-w-full sm:cp-max-w-sm cp-space-y-3">
                    <div>
                        <label class="cp-block cp-text-xs cp-font-bold cp-text-slate-700 dark:cp-text-slate-200 cp-mb-1">Your rating</label>
                        <div class="cp-flex cp-items-center cp-gap-1" role="group" aria-label="Choose a rating from 1 to 5">
                            @for($star = 1; $star <= 5; $star++)
                                <button type="button" wire:click="$set('ticketRating', {{ $star }})" aria-label="{{ $star }} out of 5" aria-pressed="{{ $ticketRating === $star ? 'true' : 'false' }}" class="cp-text-2xl cp-leading-none cp-transition cp-duration-150 hover:cp-scale-110 {{ $ticketRating >= $star ? 'cp-text-amber-400' : 'cp-text-slate-300 dark:cp-text-slate-600' }}">★</button>
                            @endfor
                            <span class="cp-ml-2 cp-text-xs cp-font-bold cp-text-slate-600 dark:cp-text-slate-300">{{ $ticketRating }}/5</span>
                        </div>
                        @error('ticketRating') <span class="cp-text-xs cp-text-rose-500">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="cp-block cp-text-xs cp-font-bold cp-text-slate-700 dark:cp-text-slate-200 cp-mb-1">Feedback (optional)</label>
                        <textarea wire:model="ticketFeedback" rows="2" maxlength="1000" class="cp-w-full cp-rounded-xl cp-border cp-border-slate-200 dark:cp-border-white/10 cp-bg-white/80 dark:cp-bg-slate-950/60 cp-p-2.5 cp-text-xs cp-text-slate-800 dark:cp-text-slate-100 focus:cp-outline-none focus:cp-ring-2 focus:cp-ring-violet-500/40" placeholder="Share your support experience"></textarea>
                        @error('ticketFeedback') <span class="cp-text-xs cp-text-rose-500">{{ $message }}</span> @enderror
                    </div>
                    <div class="cp-flex cp-items-center cp-gap-2">
                        <button type="submit" class="cp-rounded-xl cp-bg-gradient-to-r cp-from-violet-600 cp-to-indigo-600 cp-px-4 cp-py-2 cp-text-xs cp-font-bold cp-text-white cp-shadow-lg cp-shadow-violet-600/20 hover:cp-brightness-110">Submit Rating</button>
                        <button type="button" wire:click="$set('ratingTicketId', null)" class="cp-rounded-xl cp-border cp-border-slate-200 dark:cp-border-white/10 cp-px-3 cp-py-2 cp-text-xs cp-font-semibold cp-text-slate-600 dark:cp-text-slate-300">Cancel</button>
                    </div>
                </form>
            @else
                <button type="button" wire:click="openTicketRating({{ $ticket->id }})" class="cp-shrink-0 cp-rounded-xl cp-bg-gradient-to-r cp-from-violet-600 cp-to-indigo-600 cp-px-4 cp-py-2.5 cp-text-xs cp-font-bold cp-text-white cp-shadow-lg cp-shadow-violet-600/20 hover:cp-brightness-110">Rate Support</button>
            @endif
        </div>
    </section>
@endif
