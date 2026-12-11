@php
    $standaloneCurrentLocale = app()->getLocale();
    $standaloneNextLocale = $standaloneCurrentLocale === 'bn' ? 'en' : 'bn';
@endphp
<style>
    .xlink-standalone-language {
        position: fixed;
        top: 1rem;
        right: 1rem;
        z-index: 1200;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        min-height: 2.65rem;
        padding: .55rem 1rem;
        border: 1px solid rgba(255, 255, 255, .34);
        border-radius: 999px;
        background: linear-gradient(135deg, #5749D6, #1D9BF0);
        color: #FFFFFF !important;
        font: 750 .85rem/1.2 Arial, Helvetica, sans-serif;
        letter-spacing: .01em;
        text-decoration: none !important;
        box-shadow: 0 8px 22px rgba(15, 23, 42, .22);
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .xlink-standalone-language:hover,
    .xlink-standalone-language:focus-visible {
        color: #FFFFFF !important;
        transform: translateY(-1px);
        box-shadow: 0 11px 26px rgba(15, 23, 42, .3);
        outline: 3px solid rgba(29, 155, 240, .24);
        outline-offset: 2px;
    }
    .xlink-standalone-language__glyph {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.45rem;
        height: 1.45rem;
        border: 1px solid rgba(255, 255, 255, .55);
        border-radius: 50%;
        font-size: .68rem;
        font-weight: 800;
    }
    @media (max-width: 640px) {
        .xlink-standalone-language {
            top: .75rem;
            right: .75rem;
            min-height: 2.4rem;
            padding: .45rem .8rem;
        }
    }
</style>
<a
    class="xlink-standalone-language"
    href="{{ route('welcome.lang', $standaloneNextLocale) }}"
    lang="{{ $standaloneNextLocale }}"
    hreflang="{{ $standaloneNextLocale }}"
    aria-label="{{ $standaloneNextLocale === 'bn' ? 'বাংলা ভাষায় পরিবর্তন করুন' : 'Switch to English' }}"
    title="{{ $standaloneNextLocale === 'bn' ? 'বাংলা ভাষায় পরিবর্তন করুন' : 'Switch to English' }}"
>
    <span class="xlink-standalone-language__glyph" aria-hidden="true">A/আ</span>
    <span>{{ $standaloneNextLocale === 'bn' ? 'বাংলা' : 'English' }}</span>
</a>
