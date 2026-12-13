<script lang="ts">
    import { onMount } from 'svelte';
    import { partnerLanguage } from '@/lib/partner-language.svelte';
    let { dark = false }: { dark?: boolean } = $props();
    const storageKey = 'siwride.partner-language';
    onMount(() => {
        try {
            partnerLanguage.value =
                localStorage.getItem(storageKey) === 'id' ? 'id' : 'en';
        } catch {
            /* Browser storage may be unavailable. Keep the current language. */
        }
    });
    function change(language: 'en' | 'id'): void {
        partnerLanguage.value = language;

        try {
            localStorage.setItem(storageKey, partnerLanguage.value);
        } catch {
            /* Selection still works for this visit. */
        }
    }
</script>

<div class="language-switcher" class:dark>
    <span>Language</span>
    <div class="language-options" role="group" aria-label="Language">
        <button
            type="button"
            data-language="en"
            aria-label="English"
            aria-pressed={partnerLanguage.value === 'en'}
            onclick={() => change('en')}>EN</button
        >
        <button
            type="button"
            data-language="id"
            aria-label="Bahasa Indonesia"
            aria-pressed={partnerLanguage.value === 'id'}
            onclick={() => change('id')}>ID</button
        >
    </div>
</div>

<style>
    .language-switcher {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-top: 20px;
        padding-top: 16px;
        border-top: 1px solid #d8dfe4;
        font:
            13px/1.5 'Roboto',
            Arial,
            sans-serif;
        color: #46535b;
    }
    .language-switcher > span {
        white-space: nowrap;
    }
    .language-options {
        flex-shrink: 0;
        display: flex;
        padding: 3px;
        gap: 3px;
        background: #edf1f5;
        border: 1px solid #d8dfe4;
        border-radius: 8px;
    }
    button {
        min-width: 44px;
        min-height: 40px;
        border: 1px solid transparent;
        border-radius: 5px;
        background: transparent;
        color: #52616b;
        font: inherit;
        font-weight: 600;
        cursor: pointer;
    }
    button:hover {
        background: #e0e7eb;
    }
    button[aria-pressed='true'] {
        background: #fff;
        border-color: #c4ced4;
        color: #244d52;
        box-shadow: 0 1px 3px #182f391a;
    }
    button:focus-visible {
        outline: 2px solid #315e64;
        outline-offset: 2px;
    }
    .dark {
        color: #d1dedb;
        border-color: #52686b;
    }
</style>
