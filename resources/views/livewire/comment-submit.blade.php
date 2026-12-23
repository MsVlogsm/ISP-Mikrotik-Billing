<div class="container-fluid p-0 h-100 d-flex flex-column">
    @if (session()->has('message'))
        <div class="alert alert-success d-flex align-items-center rounded-3 border-0 shadow-sm mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div>{{ session('message') }}</div>
        </div>
    @endif

    <div class="rounded-4 p-3 p-md-4 mb-4 border" style="background: linear-gradient(135deg, rgba(16, 185, 129, 0.10), rgba(14, 165, 233, 0.08)); border-color: rgba(16, 185, 129, 0.18) !important;">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-2">
            <div>
                <span class="badge rounded-pill text-bg-success mb-2">Public Contact</span>
                <h4 class="fw-bold mb-1">Multi-Step Contact Hub</h4>
                <p class="small text-muted mb-0">Validation-ready contact portal for customer inquiries.</p>
            </div>
            <div class="text-end flex-shrink-0">
                <div class="small fw-bold text-success">STEP {{ $step }} / 2</div>
                <div class="small text-muted">{{ $step === 1 ? 'Contact details' : 'Your inquiry' }}</div>
            </div>
        </div>
        <div class="progress rounded-pill mt-3" style="height: 6px;">
            <div class="progress-bar bg-success rounded-pill" role="progressbar" style="width: {{ $step === 1 ? 50 : 100 }}%; transition: width .3s ease;"></div>
        </div>
    </div>

    <form wire:submit.prevent="submitComment" class="d-flex flex-column">
        @if ($step === 1)
            <div class="mb-3 row align-items-center">
                <label for="name" class="form-label col-form-label col-4 col-sm-3 mb-0"><i class="bi bi-person-fill me-1 text-primary"></i> {{ __('Name') }}<span class="text-danger">*</span></label>
                <div class="col-8 col-sm-9">
                    <input type="text" class="form-control mb-0" wire:model="name" id="name" placeholder="{{ __('Name') }}" maxlength="255">
                    <x-input-error for='name' />
                </div>
            </div>

            <div class="mb-3 row align-items-center">
                <label for="mobile" class="form-label col-form-label col-4 col-sm-3 mb-0"><i class="bi bi-telephone-fill me-1 text-primary"></i> {{ __('Mobile') }}</label>
                <div class="col-8 col-sm-9">
                    <div wire:ignore>
                        <input type="text" class="form-control mb-0" wire:model="mobile" id="mobile" x-data="intlTelInput('mobile')" placeholder="{{ __('Mobile number') }}">
                    </div>
                    <x-input-error for='mobile' />
                </div>
            </div>

            <div class="mb-2 row align-items-center">
                <label for="email" class="form-label col-form-label col-4 col-sm-3 mb-0"><i class="bi bi-envelope-fill me-1 text-primary"></i> {{ __('Email') }}</label>
                <div class="col-8 col-sm-9">
                    <input type="email" class="form-control mb-0" wire:model="email" id="email" placeholder="name@example.com">
                    <x-input-error for='email' />
                </div>
            </div>

            <p class="small text-muted ms-auto mb-3">Provide at least one contact method.</p>

            <button type="button" wire:click="nextStep" wire:loading.attr="disabled" class="btn btn-success w-100 rounded-pill mt-2">
                <span wire:loading.remove wire:target="nextStep">{{ __('Continue') }} <i class="bi bi-arrow-right ms-1"></i></span>
                <span wire:loading wire:target="nextStep" class="spinner-border spinner-border-sm me-2" role="status"></span>
            </button>
        @else
            <div class="mb-3 row align-items-start">
                <label for="comment" class="form-label col-form-label col-4 col-sm-3 mb-0 pt-1"><i class="bi bi-chat-text-fill me-1 text-primary"></i> {{ __('Message') }}<span class="text-danger">*</span></label>
                <div class="col-8 col-sm-9">
                    <textarea class="form-control mb-0" wire:model="comment" id="comment" rows="4" placeholder="{{ __('Write your message here...') }}"></textarea>
                    <x-input-error for='comment' />
                </div>
            </div>

            <div class="mb-3 row align-items-center">
                <label for="captcha" class="form-label col-form-label col-4 col-sm-3 mb-0"><i class="bi bi-shield-lock-fill me-1 text-primary"></i> {{ __('Captcha') }}<span class="text-danger">*</span></label>
                <div class="col-8 col-sm-9">
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-success fw-bold flex-shrink-0">{{ $num1 }} + {{ $num2 }} =</span>
                        <input type="text" class="form-control mb-0" wire:model="captcha" id="captcha" placeholder="{{ __('Answer') }}">
                    </div>
                    <x-input-error for='captcha' />
                </div>
            </div>

            <div class="d-flex gap-2 mt-2">
                <button type="button" wire:click="previousStep" class="btn btn-light rounded-pill flex-shrink-0">
                    <i class="bi bi-arrow-left me-1"></i>{{ __('Back') }}
                </button>
                <button type="submit" wire:loading.attr="disabled" class="btn btn-success rounded-pill flex-grow-1">
                    <span wire:loading.remove wire:target="submitComment"><i class="bi bi-send-fill me-2"></i>{{ __('Send Message') }}</span>
                    <span wire:loading wire:target="submitComment" class="spinner-border spinner-border-sm me-2" role="status"></span>
                    <span wire:loading wire:target="submitComment">{{ __('Sending...') }}</span>
                </button>
            </div>
        @endif
    </form>
</div>
