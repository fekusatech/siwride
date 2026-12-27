<?php

it('links the homepage banner to Siwride Customer on Google Play', function () {
    $page = file_get_contents(__DIR__.'/../../resources/js/pages/Welcome.svelte');
    $banner = explode('</section>', explode('class="app-download-band"', $page, 2)[1], 2)[0];

    expect($banner)->toContain('href="https://play.google.com/store/apps/details?id=com.siwride.customer"')
        ->not->toContain('APK', '/download-app');
});
