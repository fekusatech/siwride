<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import { onMount, onDestroy } from 'svelte';

    let scrolled = $state(false);
    let mobileNavOpen = $state(false);
    // Reserves the header's normal-flow height once it becomes `fixed` on
    // scroll, so content below doesn't jump up / end up hidden behind it.
    let headerHeight = $state(0);

    const handleScroll = () => {
        scrolled = window.scrollY > 50;
    };

    onMount(() => {
        window.addEventListener('scroll', handleScroll);
        handleScroll();
    });

    onDestroy(() => {
        if (typeof window !== 'undefined') {
            window.removeEventListener('scroll', handleScroll);
            document.body.classList.remove('locked');
        }
    });

    $effect(() => {
        if (typeof document !== 'undefined') {
            document.body.classList.toggle('locked', mobileNavOpen);
        }
    });

    /** Toggle accordion submenu in mobile drawer */
    function toggleSubMenu(event: MouseEvent) {
        const target = event.currentTarget as HTMLElement;
        const li = target.closest('li.dropdown');

        if (!li) {
            return;
        }

        event.preventDefault();
        li.classList.toggle('open');
    }

    /**
     * Current pathname derived reactively from Inertia page store.
     * Reacts on every navigation automatically.
     */
    const currentPath = $derived(page.url);

    /**
     * Returns true when the given href matches the current route.
     * @param href  - the nav link href
     * @param exact - true for exact match (Home /), false for prefix match
     */
    function isActive(href: string, exact = false): boolean {
        if (exact) {
            return currentPath === href;
        }

        return currentPath === href || currentPath.startsWith(href + '/');
    }

    const vehicleCategories = $derived(
        (page.props.vehicleCategories as any[]) || [],
    );
</script>

<header
    class="main-header sticky-header sticky-header--normal"
    class:scrolled
    bind:offsetHeight={headerHeight}
>
    <div class="container">
        <div class="main-header__inner">
            <div class="main-header__logo">
                <Link href="/" class="header-brand">
                    <img
                        src={page.props.settings?.logo ||
                            '/assets/images/siwride_logo.png'}
                        alt={page.props.settings?.business_name || 'Siwride'}
                        width="40"
                        height="40"
                    />
                    <span
                        >{page.props.settings?.business_name || 'SIWRIDE'}</span
                    >
                </Link>
            </div>

            <nav
                class="main-header__nav main-menu"
                aria-label="Main navigation"
            >
                <ul class="main-menu__list">
                    <li class:current={isActive('/', true)}>
                        <Link href="/">Home</Link>
                    </li>
                    <li>
                        <a href="/#our-services">Experiences</a>
                    </li>
                    <li
                        class="dropdown"
                        class:current={isActive('/about') ||
                            isActive('/about', true) ||
                            isActive('/services', true) ||
                            isActive('/area-coverage', true)}
                    >
                        <Link href="/about">About</Link>
                        <ul>
                            <li class:current={isActive('/about', true)}>
                                <Link href="/about">About Us</Link>
                            </li>
                            <li class:current={isActive('/services', true)}>
                                <Link href="/services">Our Services</Link>
                            </li>
                            <li
                                class:current={isActive('/area-coverage', true)}
                            >
                                <Link href="/area-coverage">Area Coverage</Link>
                            </li>
                        </ul>
                    </li>
                    <li class="dropdown" class:current={isActive('/vehicles')}>
                        <Link href="/vehicles">Vehicles</Link>
                        <ul>
                            {#each vehicleCategories as category (category.slug)}
                                <li
                                    class:current={isActive(
                                        `/vehicles/${category.slug}`,
                                        true,
                                    )}
                                >
                                    <Link href={`/vehicles/${category.slug}`}
                                        >{category.title}</Link
                                    >
                                </li>
                            {/each}
                        </ul>
                    </li>
                    <li
                        class="dropdown"
                        class:current={isActive('/pages') ||
                            isActive('/testimonials', true) ||
                            isActive('/faq', true) ||
                            isActive('/terms', true) ||
                            isActive('/privacy', true)}
                    >
                        <Link href="/pages">Pages</Link>
                        <ul>
                            <li class:current={isActive('/testimonials', true)}>
                                <Link href="/testimonials">Testimonials</Link>
                            </li>
                            <li class:current={isActive('/faq', true)}>
                                <Link href="/faq">FAQ</Link>
                            </li>
                            <li class:current={isActive('/terms', true)}>
                                <Link href="/terms">Terms &amp; Conditions</Link
                                >
                            </li>
                            <li class:current={isActive('/privacy', true)}>
                                <Link href="/privacy">Privacy Policy</Link>
                            </li>
                        </ul>
                    </li>
                    <li class="dropdown" class:current={isActive('/booking')}>
                        <Link href="/booking">Booking</Link>
                        <ul>
                            <li
                                class:current={isActive(
                                    '/booking/airport-transfer',
                                    true,
                                )}
                            >
                                <Link href="/booking/airport-transfer"
                                    >Airport Transfer</Link
                                >
                            </li>
                            <li class:current={isActive('/booking/tour', true)}>
                                <Link href="/booking/tour">Tour Package</Link>
                            </li>
                            <li
                                class:current={isActive(
                                    '/booking/sharing-ride',
                                    true,
                                )}
                            >
                                <Link href="/booking/sharing-ride"
                                    >Sharing Ride</Link
                                >
                            </li>
                            <li
                                class:current={isActive(
                                    '/booking/hourly',
                                    true,
                                )}
                            >
                                <Link href="/booking/hourly"
                                    >Hourly Service</Link
                                >
                            </li>
                        </ul>
                    </li>
                    <li class:current={isActive('/promos', true)}>
                        <Link href="/promos">Promo</Link>
                    </li>
                    <li
                        class="dropdown"
                        class:current={isActive('/drive-with-us', true) ||
                            isActive('/partners', true) ||
                            isActive('/become-partner', true)}
                    >
                        <Link href="/partners">Partners</Link>
                        <ul>
                            <li
                                class:current={isActive('/drive-with-us', true)}
                            >
                                <Link href="/drive-with-us">Drive with Us</Link>
                            </li>
                            <li class:current={isActive('/partners', true)}>
                                <Link href="/partners">Our Partners</Link>
                            </li>
                            <li
                                class:current={isActive(
                                    '/become-partner',
                                    true,
                                )}
                            >
                                <Link href="/become-partner"
                                    >Become a Partner</Link
                                >
                            </li>
                        </ul>
                    </li>
                    <li class:current={isActive('/contact', true)}>
                        <Link href="/contact">Contact</Link>
                    </li>
                </ul>
            </nav>

            <div class="main-header__right">
                <button
                    class="mobile-nav__btn mobile-nav__toggler"
                    aria-label="Open mobile menu"
                    aria-expanded={mobileNavOpen}
                    aria-controls="public-mobile-navigation"
                    onclick={() => (mobileNavOpen = true)}
                >
                    <span></span>
                    <span></span>
                    <span></span>
                </button>

                {#if page.props.auth?.customer}
                    <div class="main-header__btn">
                        <a href="/customer/profile" class="travhub-btn"
                            ><span>Profile</span></a
                        >
                    </div>
                {:else}
                    <div class="main-header__btn">
                        <a href="/customer/login" class="travhub-btn"
                            ><span>Log in</span></a
                        >
                    </div>
                {/if}
            </div>
        </div>
    </div>
</header>

{#if scrolled}
    <div style="height: {headerHeight}px;" aria-hidden="true"></div>
{/if}

<!-- ==================== Mobile Nav Drawer ==================== -->
<svelte:window
    onkeydown={(event) => {
        if (event.key === 'Escape') {
            mobileNavOpen = false;
        }
    }}
/>

<div
    id="public-mobile-navigation"
    class="mobile-nav__wrapper site-mobile-nav"
    class:expanded={mobileNavOpen}
    inert={!mobileNavOpen}
>
    <!-- svelte-ignore a11y_click_events_have_key_events -->
    <!-- svelte-ignore a11y_no_static_element_interactions -->
    <div
        class="mobile-nav__overlay"
        onclick={() => (mobileNavOpen = false)}
    ></div>

    <div class="mobile-nav__content">
        <button
            class="mobile-nav__close"
            aria-label="Close mobile menu"
            onclick={() => (mobileNavOpen = false)}
        >
            <i class="fa fa-times"></i>
        </button>

        <div class="logo-box">
            <a href="/" class="header-brand">
                <img
                    src={page.props.settings?.logo ||
                        '/assets/images/siwride_logo.png'}
                    width="40"
                    height="40"
                    alt={page.props.settings?.business_name || 'Siwride'}
                />
                <span>{page.props.settings?.business_name || 'SIWRIDE'}</span>
            </a>
        </div>

        <div class="mobile-nav__container">
            <ul class="main-menu__list">
                <li class:current={isActive('/', true)}>
                    <a href="/" onclick={() => (mobileNavOpen = false)}>Home</a>
                </li>
                <li
                    class="dropdown"
                    class:current={isActive('/about') ||
                        isActive('/about', true) ||
                        isActive('/services', true) ||
                        isActive('/area-coverage', true)}
                >
                    <!-- svelte-ignore a11y_invalid_attribute -->
                    <a href="#" onclick={toggleSubMenu}>
                        About <i class="fa fa-angle-down"></i>
                    </a>
                    <ul>
                        <li class:current={isActive('/about', true)}>
                            <a
                                href="/about"
                                onclick={() => (mobileNavOpen = false)}
                                >About Us</a
                            >
                        </li>
                        <li class:current={isActive('/services', true)}>
                            <a
                                href="/services"
                                onclick={() => (mobileNavOpen = false)}
                                >Our Services</a
                            >
                        </li>
                        <li class:current={isActive('/area-coverage', true)}>
                            <a
                                href="/area-coverage"
                                onclick={() => (mobileNavOpen = false)}
                                >Area Coverage</a
                            >
                        </li>
                    </ul>
                </li>
                <li class="dropdown" class:current={isActive('/vehicles')}>
                    <!-- svelte-ignore a11y_invalid_attribute -->
                    <a href="#" onclick={toggleSubMenu}>
                        Vehicles <i class="fa fa-angle-down"></i>
                    </a>
                    <ul>
                        {#each vehicleCategories as category (category.slug)}
                            <li
                                class:current={isActive(
                                    `/vehicles/${category.slug}`,
                                    true,
                                )}
                            >
                                <a
                                    href={`/vehicles/${category.slug}`}
                                    onclick={() => (mobileNavOpen = false)}
                                    >{category.title}</a
                                >
                            </li>
                        {/each}
                    </ul>
                </li>
                <li
                    class="dropdown"
                    class:current={isActive('/pages') ||
                        isActive('/testimonials', true) ||
                        isActive('/faq', true) ||
                        isActive('/terms', true) ||
                        isActive('/privacy', true)}
                >
                    <!-- svelte-ignore a11y_invalid_attribute -->
                    <a href="#" onclick={toggleSubMenu}>
                        Pages <i class="fa fa-angle-down"></i>
                    </a>
                    <ul>
                        <li class:current={isActive('/testimonials', true)}>
                            <a
                                href="/testimonials"
                                onclick={() => (mobileNavOpen = false)}
                                >Testimonials</a
                            >
                        </li>
                        <li class:current={isActive('/faq', true)}>
                            <a
                                href="/faq"
                                onclick={() => (mobileNavOpen = false)}>FAQ</a
                            >
                        </li>
                        <li class:current={isActive('/terms', true)}>
                            <a
                                href="/terms"
                                onclick={() => (mobileNavOpen = false)}
                                >Terms &amp; Conditions</a
                            >
                        </li>
                        <li class:current={isActive('/privacy', true)}>
                            <a
                                href="/privacy"
                                onclick={() => (mobileNavOpen = false)}
                                >Privacy Policy</a
                            >
                        </li>
                    </ul>
                </li>
                <li class="dropdown" class:current={isActive('/booking')}>
                    <!-- svelte-ignore a11y_invalid_attribute -->
                    <a href="#" onclick={toggleSubMenu}>
                        Booking <i class="fa fa-angle-down"></i>
                    </a>
                    <ul>
                        <li
                            class:current={isActive(
                                '/booking/airport-transfer',
                                true,
                            )}
                        >
                            <a
                                href="/booking/airport-transfer"
                                onclick={() => (mobileNavOpen = false)}
                                >Airport Transfer</a
                            >
                        </li>
                        <li class:current={isActive('/booking/tour', true)}>
                            <a
                                href="/booking/tour"
                                onclick={() => (mobileNavOpen = false)}
                                >Tour Package</a
                            >
                        </li>
                        <li
                            class:current={isActive(
                                '/booking/sharing-ride',
                                true,
                            )}
                        >
                            <a
                                href="/booking/sharing-ride"
                                onclick={() => (mobileNavOpen = false)}
                                >Sharing Ride</a
                            >
                        </li>
                        <li class:current={isActive('/booking/hourly', true)}>
                            <a
                                href="/booking/hourly"
                                onclick={() => (mobileNavOpen = false)}
                                >Hourly Service</a
                            >
                        </li>
                    </ul>
                </li>
                <li class:current={isActive('/promos', true)}>
                    <a href="/promos" onclick={() => (mobileNavOpen = false)}
                        >Promo</a
                    >
                </li>
                <li
                    class="dropdown"
                    class:current={isActive('/drive-with-us', true) ||
                        isActive('/partners', true) ||
                        isActive('/become-partner', true)}
                >
                    <!-- svelte-ignore a11y_invalid_attribute -->
                    <a href="#" onclick={toggleSubMenu}>
                        Partners <i class="fa fa-angle-down"></i>
                    </a>
                    <ul>
                        <li class:current={isActive('/drive-with-us', true)}>
                            <a
                                href="/drive-with-us"
                                onclick={() => (mobileNavOpen = false)}
                                >Drive with Us</a
                            >
                        </li>
                        <li class:current={isActive('/partners', true)}>
                            <a
                                href="/partners"
                                onclick={() => (mobileNavOpen = false)}
                                >Our Partners</a
                            >
                        </li>
                        <li class:current={isActive('/become-partner', true)}>
                            <a
                                href="/become-partner"
                                onclick={() => (mobileNavOpen = false)}
                                >Become a Partner</a
                            >
                        </li>
                    </ul>
                </li>
                <li class:current={isActive('/contact', true)}>
                    <a href="/contact" onclick={() => (mobileNavOpen = false)}
                        >Contact</a
                    >
                </li>
            </ul>
        </div>

        <!-- Login / Dashboard button -->
        <div class="mobile-nav__btn-wrap">
            {#if page.props.auth?.customer}
                <a
                    href="/customer/profile"
                    class="travhub-btn"
                    style="width: 100%; justify-content: center; display: flex;"
                    onclick={() => (mobileNavOpen = false)}
                >
                    <span>Profile</span>
                </a>
            {:else}
                <a
                    href="/customer/login"
                    class="travhub-btn"
                    style="width: 100%; justify-content: center; display: flex;"
                    onclick={() => (mobileNavOpen = false)}
                >
                    <span>Log in</span>
                </a>
            {/if}
        </div>

        <ul class="mobile-nav__contact list-unstyled">
            <li>
                <i class="fa fa-envelope"></i>
                <a href="mailto:info@siwride.com">info@siwride.com</a>
            </li>
            <li>
                <i class="fa fa-phone-alt"></i>
                <a href="tel:+6281234567890">+62 812-3456-7890</a>
            </li>
        </ul>

        <div class="mobile-nav__social">
            <a
                href="https://facebook.com"
                target="_blank"
                rel="noopener noreferrer"
            >
                <i class="fab fa-facebook-f" aria-hidden="true"></i>
                <span class="sr-only">Facebook</span>
            </a>
            <a
                href="https://instagram.com"
                target="_blank"
                rel="noopener noreferrer"
            >
                <i class="fab fa-instagram" aria-hidden="true"></i>
                <span class="sr-only">Instagram</span>
            </a>
            <a
                href="https://twitter.com"
                target="_blank"
                rel="noopener noreferrer"
            >
                <i class="fab fa-twitter" aria-hidden="true"></i>
                <span class="sr-only">Twitter</span>
            </a>
        </div>
    </div>
</div>

<style>
    .main-header {
        height: 72px;
        background: #fff;
        border-bottom: 1px solid #e5e7eb;
        z-index: 9999;
        transition: box-shadow 180ms ease;
    }

    .main-header.scrolled {
        position: fixed;
        inset: 0 0 auto;
        box-shadow: 0 4px 20px rgb(15 23 42 / 6%);
    }

    .main-header > .container {
        width: 100%;
        max-width: 1368px;
        height: 100%;
        padding-inline: 24px;
    }

    .main-header__inner {
        height: 100%;
        gap: 24px;
        padding: 0;
        border-radius: 0;
    }

    .main-header .main-header__logo {
        width: auto !important;
        min-width: 0 !important;
        padding: 0;
        border-radius: 0;
        background: transparent;
        flex-shrink: 0;
    }

    .main-header__logo :global(a),
    .header-brand {
        display: flex;
        align-items: center;
        gap: 10px;
        color: var(--travhub-base, #d11f1f);
        text-decoration: none;
    }

    .main-header__logo img,
    .header-brand img {
        width: 40px;
        height: 40px;
        object-fit: contain;
        flex-shrink: 0;
    }

    .main-header__logo span,
    .header-brand span {
        font-size: 22px;
        font-weight: 700;
        letter-spacing: -0.5px;
        white-space: nowrap;
    }

    .main-header__nav {
        height: 100%;
        margin-inline: auto;
    }

    .main-header__nav :global(.main-menu__list) {
        height: 100%;
        gap: 20px;
    }

    .main-header__nav :global(.main-menu__list > li) {
        display: flex;
        align-items: center;
        height: 100%;
        padding: 0;
        margin: 0 !important;
    }

    .main-header__nav :global(.main-menu__list > li > a) {
        height: 100%;
        font-size: 14px;
        font-weight: 500;
        text-transform: none;
        white-space: nowrap;
        text-shadow: none;
    }

    .main-header__nav :global(.main-menu__list > li.dropdown > a::after) {
        content: '';
        width: 6px;
        height: 6px;
        margin: -3px 0 0 8px;
        border-right: 1.5px solid currentColor;
        border-bottom: 1.5px solid currentColor;
        transform: rotate(45deg);
    }

    .main-header__nav :global(.main-menu__list > li > ul) {
        top: calc(100% - 4px);
        left: -12px;
        height: auto;
        min-width: 224px;
        gap: 0;
        padding: 6px;
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        box-shadow: 0 12px 30px rgb(15 23 42 / 10%);
        transition:
            opacity 150ms ease,
            visibility 150ms ease;
        transform: none;
    }

    .main-header__nav :global(.main-menu__list > li:focus-within > ul) {
        opacity: 1;
        visibility: visible;
        transform: none;
    }

    .main-header__nav :global(.main-menu__list li ul li > a) {
        padding: 8px 12px;
        margin: 0;
        border-radius: 6px;
        font-size: 14px;
        line-height: 24px;
        text-transform: none;
    }

    .main-header__nav :global(.main-menu__list li ul li > a::after) {
        display: none;
    }

    .main-header__right {
        flex-shrink: 0;
        gap: 16px;
    }

    .main-header__btn {
        min-width: 0;
    }

    .main-header :global(.travhub-btn),
    .site-mobile-nav :global(.travhub-btn) {
        height: 40px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 20px;
        border-radius: 8px;
        font-size: 14px;
        line-height: 20px;
    }

    .main-header .mobile-nav__btn {
        width: 44px;
        height: 44px;
        justify-content: center;
        margin: 0;
        padding: 10px;
        border: 0;
        border-radius: 8px;
        background: transparent;
    }

    .main-header :global(:focus-visible),
    .site-mobile-nav :global(:focus-visible) {
        outline: 2px solid var(--travhub-base, #d11f1f);
        outline-offset: 3px;
    }

    @media (max-width: 1199px) {
        .main-header {
            height: 64px;
        }

        .main-header__nav {
            display: none;
        }

        .main-header__right {
            margin-left: auto;
        }
    }

    .site-mobile-nav {
        z-index: 10000;
    }

    .site-mobile-nav :global(.mobile-nav__content) {
        width: min(360px, calc(100vw - 32px));
        padding: 24px;
        background: #fff;
        box-shadow: 8px 0 32px rgb(15 23 42 / 12%);
    }

    .site-mobile-nav :global(.logo-box) {
        margin-bottom: 24px;
    }

    .mobile-nav__close {
        position: absolute;
        top: 24px;
        right: 16px;
        width: 36px;
        height: 36px;
        padding: 0;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: #334155;
        font-size: 20px;
    }

    .site-mobile-nav :global(.main-menu__list .dropdown > ul) {
        display: none;
        padding: 4px 0 4px 12px;
        border: 0;
    }

    .site-mobile-nav :global(.main-menu__list .dropdown.open > ul) {
        display: block;
    }

    .site-mobile-nav :global(.main-menu__list li),
    .site-mobile-nav :global(.main-menu__list li > a) {
        border-color: #eef0f2;
    }

    .site-mobile-nav :global(.main-menu__list li > a) {
        height: auto;
        min-height: 44px;
        padding: 8px 0;
        color: #334155;
        font-size: 14px;
        font-weight: 500;
        text-transform: none;
    }

    .site-mobile-nav :global(.main-menu__list li.current > a),
    .site-mobile-nav :global(.main-menu__list li > a:hover) {
        color: var(--travhub-base, #d11f1f);
    }

    .site-mobile-nav :global(.dropdown.open > a .fa-angle-down) {
        transform: rotate(180deg);
    }

    .site-mobile-nav :global(.mobile-nav__btn-wrap) {
        margin: 24px 0;
    }

    .site-mobile-nav :global(.mobile-nav__contact a),
    .site-mobile-nav :global(.mobile-nav__social a) {
        color: #475569;
    }
</style>
