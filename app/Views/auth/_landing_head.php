<?php
/**
 * <head> for the landing-style login / register pages (login_landing.php, register_landing.php).
 * Expects: $pageTitle.
 * Keeps the circle reveal from the landing page: the click point is read from sessionStorage ('nexusWipe').
 */
$asset = static fn (string $path) => base_url($path) . '?v=' . @filemtime(FCPATH . $path);
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= esc($pageTitle) ?> | NEXUS Centralized Digital Repository</title>
<?= view('partials/favicon') ?>

<!-- Left-side photo: start downloading it first so it's ready before the page paints -->
<link rel="preload" as="image" href="<?= base_url('assets/images/Hostel-pic-auth.jpg') ?>" fetchpriority="high">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Monoton&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="<?= $asset('assets/css/flash.css') ?>">
<link rel="stylesheet" href="<?= $asset('assets/css/auth_landing.css') ?>">

<!-- Arriving from a Login / Register link: reveal this page in a circle from where it was clicked.
     Modern browsers draw the circle over the previous page (view transition);
     older browsers reveal this page on its own. -->
<script>
    (function () {
        let saved = null;
        try {
            saved = JSON.parse(sessionStorage.getItem('nexusWipe') || 'null');
            sessionStorage.removeItem('nexusWipe');
        } catch (e) { /* storage blocked */ }

        const root = document.documentElement;
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        // Switching between Sign in and Sign up: the left (photo) side stays still; only the form side circles in
        const isAuthPath = (url) => { try { return /\/(login|register)\/?$/.test(new URL(url, location.href).pathname); } catch (e) { return false; } };
        // Only for a real click from the other page (saved click point + referrer is the *other* auth page),
        // not a refresh: a refresh keeps the old referrer, and should play the full intro
        const fromOtherAuth = (() => {
            try { return isAuthPath(document.referrer) && new URL(document.referrer).pathname !== location.pathname; } catch (e) { return false; }
        })();
        if (saved && fromOtherAuth) root.classList.add('from-auth');

        // Leaving for the other auth page: name the left side here too, so the browser keeps this page's
        // already-painted picture on screen during the switch (no flash while the new page's photo loads)
        window.addEventListener('pageswap', (e) => {
            const to = e.activation && e.activation.entry && e.activation.entry.url;
            const brand = document.querySelector('.auth-brand');
            if (e.viewTransition && brand && to && isAuthPath(to)) brand.style.viewTransitionName = 'auth-brand';
        });
        // Back button (page restored from cache): clear that name again
        window.addEventListener('pageshow', (e) => {
            const brand = document.querySelector('.auth-brand');
            if (e.persisted && brand) brand.style.viewTransitionName = '';
        });
        const useCircle = saved && !reduce;

        if (useCircle) {
            root.style.setProperty('--wx', (saved.x * window.innerWidth) + 'px');
            root.style.setProperty('--wy', (saved.y * window.innerHeight) + 'px');
        }

        if ('CSSViewTransitionRule' in window) {
            window.addEventListener('pagereveal', e => {
                if (e.viewTransition) {
                    if (useCircle) root.classList.add('vt-wipe');
                    else e.viewTransition.skipTransition(); // no click origin: just show the page
                } else if (useCircle) {
                    root.classList.add('wipe-in');
                }
            });
        } else if (useCircle) {
            root.classList.add('wipe-in');
        }
    })();
</script>
