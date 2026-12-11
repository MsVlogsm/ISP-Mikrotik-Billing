<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Minimalist Coverage Engine · {{ siteUrlSettings('site_name') ?? config('app.name') }}</title>
    @vite(['resources/sass/main-site.scss', 'resources/js/main-site.js'])
    <x-main-site-theme />
    <style>
        body{min-height:100vh;background:radial-gradient(circle at 15% 10%,rgba(29,155,240,.14),transparent 32%),var(--bs-body-bg);color:var(--bs-body-color)}
        .coverage-shell{max-width:920px;margin:0 auto;padding:clamp(1.25rem,4vw,3.5rem) 1rem}
        .coverage-card{border:1px solid var(--bs-border-color);border-radius:24px;background:var(--bs-body-bg);box-shadow:0 18px 55px rgba(15,23,42,.08);overflow:hidden}
        .coverage-hero{padding:clamp(1.5rem,4vw,2.5rem);background:linear-gradient(125deg,#10213a,#19456a);color:#fff}
        .coverage-hero h1{font-size:clamp(1.7rem,4vw,2.5rem);font-weight:850;letter-spacing:-.04em}
        .coverage-hero p{color:#d0e3f5;max-width:650px;margin:0}
        .coverage-body{padding:clamp(1.25rem,4vw,2rem)}
        .coverage-result{border-radius:16px;padding:1.1rem 1.25rem;background:var(--bs-secondary-bg);border:1px solid var(--bs-border-color)}
    </style>
</head>
<body>
    @include('layouts.partials.language-switcher-standalone')
    <main class="coverage-shell">
        <div class="mb-3 d-flex justify-content-between align-items-center gap-3"><a href="{{ url('/') }}" class="text-decoration-none fw-bold">{{ siteUrlSettings('site_name') ?? config('app.name') }}</a><a href="{{ url('/') }}" class="btn btn-sm btn-outline-secondary">Back to Home</a></div>
        <section class="coverage-card">
            <header class="coverage-hero"><div class="small fw-bold text-uppercase mb-2" style="letter-spacing:.14em;color:#83d6ff">Service Availability</div><h1>Minimalist Coverage Engine</h1><p>(Recently Redesigned) Aesthetic network explorer to check service availability by Division and City.</p></header>
            <div class="coverage-body">
                <form method="GET" action="{{ route('coverage.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-5"><label for="coverage-division" class="form-label fw-semibold">Division</label><select id="coverage-division" name="division" class="form-select form-select-lg" required onchange="this.form.city_id.value='';this.form.submit()"><option value="">Select Division</option>@foreach($divisions as $division)<option value="{{ $division }}" @selected($selectedDivision===$division)>{{ $division }}</option>@endforeach</select></div>
                    <div class="col-12 col-md-5"><label for="coverage-city" class="form-label fw-semibold">City / District</label><select id="coverage-city" name="city_id" class="form-select form-select-lg" required {{ $selectedDivision===''?'disabled':'' }}><option value="">Select City / District</option>@foreach($cities as $city)<option value="{{ $city->id }}" @selected((int)request('city_id')===(int)$city->id)>{{ $city->name }}</option>@endforeach</select></div>
                    <div class="col-12 col-md-2"><button class="btn btn-primary btn-lg w-100" type="submit" {{ $selectedDivision===''?'disabled':'' }}>Check</button></div>
                </form>
                @if($selectedCity)
                    @php
                        $statusText = match($selectedCity->coverage_status) {'available'=>'Service Available','coming_soon'=>'Coming Soon','not_available'=>'Not Available Yet',default=>'Please Contact Us to Confirm'};
                        $statusClass = match($selectedCity->coverage_status) {'available'=>'text-success','coming_soon'=>'text-warning','not_available'=>'text-muted',default=>'text-primary'};
                    @endphp
                    <div class="coverage-result mt-4"><div class="small text-muted mb-1">{{ $selectedCity->division_name }} · {{ $selectedCity->name }}</div><h2 class="h4 fw-bold mb-2 {{ $statusClass }}">{{ $statusText }}</h2>@if($selectedCity->coverage_note)<p class="mb-0">{{ $selectedCity->coverage_note }}</p>@elseif(!$selectedCity->coverage_status)<p class="mb-0 text-muted">This area has not been configured with a confirmed coverage status. Please contact our team for verification.</p>@else<p class="mb-0 text-muted">Contact our team to confirm the exact connection location and availability.</p>@endif</div>
                @elseif($divisions->isEmpty())
                    <div class="coverage-result mt-4"><h2 class="h6 fw-bold">Coverage information is being configured</h2><p class="mb-0 text-muted">Please contact our team to confirm service availability in your area.</p></div>
                @endif
            </div>
        </section>
        <p class="small text-center text-muted mt-3 mb-0">Coverage status is maintained by the network administration team and may require a location-level confirmation.</p>
    </main>
</body>
</html>
