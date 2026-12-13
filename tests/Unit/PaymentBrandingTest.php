<?php

it('keeps payment provider branding out of website copy', function () {
    $pages = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/js/pages'));

    foreach ($pages as $page) {
        if ($page->getExtension() !== 'svelte') {
            continue;
        }

        $markup = preg_replace('/<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>|<!--.*?-->/s', '', file_get_contents($page->getPathname()));
        $copy = strip_tags(preg_replace('/\{[^{}]*\}/s', '', $markup));

        expect(strtolower($copy), $page->getPathname())->not->toContain('xendit');
    }
});

it('keeps payment provider branding out of Flutter text labels', function () {
    $sources = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../flutter/lib'));

    foreach ($sources as $source) {
        if ($source->getExtension() !== 'dart') {
            continue;
        }

        $contents = preg_replace('/^\s*\/\/.*$/m', '', file_get_contents($source->getPathname()));
        $contents = preg_replace('/[\'"][^\'"\n]*xendit\.co[^\'"\n]*[\'"]/i', '', $contents);

        expect(strtolower($contents), $source->getPathname())->not->toContain('xendit');
    }
});
