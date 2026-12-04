<section id="connection-request" class="py-5" style="background: linear-gradient(135deg, rgba(16, 185, 129, 0.08), rgba(14, 165, 233, 0.08));">
    <div class="container">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-5">
                <span class="badge rounded-pill text-bg-success px-3 py-2 mb-3">Customer Onboarding</span>
                <h2 class="fw-bold mb-3">{{ __('Connection Request Wizard') }}</h2>
                <p class="text-muted mb-0">Guided flow to capture customer leads and service requests directly into the Admin CRM.</p>
            </div>
            <div class="col-lg-7">
                <div id="connection-request-wizard" class="card border-0 shadow-lg rounded-4 overflow-hidden" data-start-step="{{ $errors->hasAny(['district', 'thana', 'area_id', 'area_text', 'remarks']) ? 3 : ($errors->hasAny(['connection_type', 'package_id', 'expected_date']) ? 2 : 1) }}">
                    <div class="card-body p-3 p-md-4 p-xl-5">
                        @if (session('connection_request_sent'))
                            <div class="alert alert-success border-0 rounded-3 mb-4" role="status">
                                <i class="bi bi-check-circle-fill me-2"></i>{{ __('Your connection request has been submitted successfully.') }}
                            </div>
                        @endif

                        @if ($errors->any())
                            <div class="alert alert-danger border-0 rounded-3 mb-4" role="alert">
                                {{ $errors->first() }}
                            </div>
                        @endif

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-semibold text-success" data-wizard-label>Step 1 of 3 · Contact</span>
                            <span class="small text-muted" data-wizard-count>1 / 3</span>
                        </div>
                        <div class="progress rounded-pill mb-4" style="height: 7px;">
                            <div class="progress-bar bg-success rounded-pill" data-wizard-progress style="width: 33.333%;"></div>
                        </div>

                        <form method="POST" action="{{ route('connection-requests.store') }}" novalidate>
                            @csrf

                            <div data-wizard-step="1">
                                <h4 class="fw-bold mb-1">{{ __('Contact Details') }}</h4>
                                <p class="small text-muted mb-4">{{ __('Tell us how to reach you.') }}</p>
                                <div class="mb-3">
                                    <label for="connection-prospect-name" class="form-label fw-semibold">{{ __('Full Name') }} <span class="text-danger">*</span></label>
                                    <input id="connection-prospect-name" name="prospect_name" type="text" class="form-control form-control-lg rounded-3" value="{{ old('prospect_name') }}" maxlength="160" required autocomplete="name">
                                    @error('prospect_name') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="connection-mobile" class="form-label fw-semibold">{{ __('Mobile Number') }} <span class="text-danger">*</span></label>
                                        <input id="connection-mobile" name="mobile1" type="tel" class="form-control rounded-3" value="{{ old('mobile1') }}" maxlength="30" required autocomplete="tel">
                                        @error('mobile1') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="connection-email" class="form-label fw-semibold">{{ __('Email') }}</label>
                                        <input id="connection-email" name="email" type="email" class="form-control rounded-3" value="{{ old('email') }}" maxlength="190" autocomplete="email">
                                        @error('email') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            </div>

                            <div data-wizard-step="2" hidden>
                                <h4 class="fw-bold mb-1">{{ __('Choose Your Service') }}</h4>
                                <p class="small text-muted mb-4">{{ __('Select the connection type and package you are interested in.') }}</p>
                                <div class="mb-3">
                                    <label for="connection-type" class="form-label fw-semibold">{{ __('Connection Type') }} <span class="text-danger">*</span></label>
                                    <select id="connection-type" name="connection_type" class="form-select form-select-lg rounded-3" required>
                                        <option value="">{{ __('Select connection type') }}</option>
                                        @foreach (['Home (PPPoE)', 'Office (PPPoE)', 'Corporate', 'Shared / Wi-Fi', 'Other'] as $type)
                                            <option value="{{ $type }}" @selected(old('connection_type') === $type)>{{ $type }}</option>
                                        @endforeach
                                    </select>
                                    @error('connection_type') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-7">
                                        <label for="connection-package" class="form-label fw-semibold">{{ __('Preferred Package') }}</label>
                                        <select id="connection-package" name="package_id" class="form-select rounded-3">
                                            <option value="">{{ __('No package selected') }}</option>
                                            @foreach ($packages as $package)
                                                <option value="{{ $package->id }}" @selected((string) old('package_id') === (string) $package->id)>{{ $package->package }} · {{ number_format((float) $package->price, 2) }}</option>
                                            @endforeach
                                        </select>
                                        @error('package_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-5">
                                        <label for="connection-date" class="form-label fw-semibold">{{ __('Expected Date') }}</label>
                                        <input id="connection-date" name="expected_date" type="date" class="form-control rounded-3" value="{{ old('expected_date') }}" min="{{ now()->toDateString() }}">
                                        @error('expected_date') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            </div>

                            <div data-wizard-step="3" hidden>
                                <h4 class="fw-bold mb-1">{{ __('Service Location') }}</h4>
                                <p class="small text-muted mb-4">{{ __('Share the area where you need the connection.') }}</p>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="connection-district" class="form-label fw-semibold">{{ __('District') }}</label>
                                        <input id="connection-district" name="district" type="text" class="form-control rounded-3" value="{{ old('district') }}" maxlength="100">
                                        @error('district') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="connection-thana" class="form-label fw-semibold">{{ __('Thana / Upazila') }}</label>
                                        <input id="connection-thana" name="thana" type="text" class="form-control rounded-3" value="{{ old('thana') }}" maxlength="100">
                                        @error('thana') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="connection-area" class="form-label fw-semibold">{{ __('Area / POP') }}</label>
                                        <input id="connection-area" name="area_id" type="text" class="form-control rounded-3" value="{{ old('area_id') }}" maxlength="80">
                                        @error('area_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="connection-landmark" class="form-label fw-semibold">{{ __('Landmark / Area Details') }}</label>
                                        <input id="connection-landmark" name="area_text" type="text" class="form-control rounded-3" value="{{ old('area_text') }}" maxlength="160">
                                        @error('area_text') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-12">
                                        <label for="connection-remarks" class="form-label fw-semibold">{{ __('Additional Information') }}</label>
                                        <textarea id="connection-remarks" name="remarks" rows="3" class="form-control rounded-3" maxlength="2000">{{ old('remarks') }}</textarea>
                                        @error('remarks') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center gap-2 mt-4 pt-3 border-top">
                                <button type="button" data-wizard-prev class="btn btn-light rounded-pill px-4" hidden>
                                    <i class="bi bi-arrow-left me-1"></i>{{ __('Back') }}
                                </button>
                                <button type="button" data-wizard-next class="btn btn-success rounded-pill px-4 ms-auto">
                                    {{ __('Continue') }} <i class="bi bi-arrow-right ms-1"></i>
                                </button>
                                <button type="submit" data-wizard-submit class="btn btn-success rounded-pill px-4 ms-auto" hidden>
                                    {{ __('Submit Request') }} <i class="bi bi-send ms-1"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
    (() => {
        const initConnectionRequestWizard = () => {
            const wizard = document.getElementById('connection-request-wizard');
            if (!wizard || wizard.dataset.initialized === 'true') return;

            wizard.dataset.initialized = 'true';

            const form = wizard.querySelector('form');
            const steps = [...wizard.querySelectorAll('[data-wizard-step]')];
            const label = wizard.querySelector('[data-wizard-label]');
            const count = wizard.querySelector('[data-wizard-count]');
            const progress = wizard.querySelector('[data-wizard-progress]');
            const previous = wizard.querySelector('[data-wizard-prev]');
            const next = wizard.querySelector('[data-wizard-next]');
            const submit = wizard.querySelector('[data-wizard-submit]');
            const labels = ['Contact', 'Service', 'Location'];
            let current = Number(wizard.dataset.startStep || 1);

            const render = () => {
                steps.forEach((step, index) => {
                    step.hidden = index + 1 !== current;
                });
                label.textContent = 'Step ' + current + ' of 3 · ' + labels[current - 1];
                count.textContent = current + ' / 3';
                progress.style.width = (current / 3 * 100) + '%';
                previous.hidden = current === 1;
                next.hidden = current === 3;
                submit.hidden = current !== 3;
            };

            const validateCurrentStep = () => {
                const activeStep = steps[current - 1];
                const fields = [...activeStep.querySelectorAll('input, select, textarea')];

                for (const field of fields) {
                    if (!field.checkValidity()) {
                        field.reportValidity();
                        field.focus();
                        return false;
                    }
                }

                return true;
            };

            next.addEventListener('click', () => {
                if (!validateCurrentStep()) return;
                current = Math.min(3, current + 1);
                render();
            });

            previous.addEventListener('click', () => {
                current = Math.max(1, current - 1);
                render();
            });

            form.addEventListener('submit', (event) => {
                if (!validateCurrentStep()) event.preventDefault();
            });

            render();
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initConnectionRequestWizard, { once: true });
        } else {
            initConnectionRequestWizard();
        }
    })();
</script>
