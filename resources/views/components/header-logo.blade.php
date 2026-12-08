@props(['logo'])

<span class="xi-header-logo" aria-hidden="true">
    <img class="xi-header-logo__base" src="{{ $logo['src'] }}" width="38" height="38" alt="">
    @isset($logo['overlay'])
        <img class="xi-header-logo__overlay" src="{{ $logo['overlay'] }}" width="62" height="62" alt="">
    @endisset
</span>
