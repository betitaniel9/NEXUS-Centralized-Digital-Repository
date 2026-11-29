<?php
/**
 * Left half of the landing-style login / register pages: campus photo with the landing page's
 * see-through navy panel (wavy right edge), the "CICS NEXUS" title and a short tagline.
 * Expects: $tagline (string, may contain <span class="auth-highlight">…</span>).
 */
?>
<section class="auth-brand" aria-label="CICS Nexus">
    <!-- Campus photo on its own layer so the intro can zoom it without moving the text -->
    <div class="auth-brand-photo" aria-hidden="true"></div>

    <a href="<?= base_url('/') ?>" class="auth-back">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        <span>Back to home</span>
    </a>

    <div class="auth-brand-inner">
        <img src="<?= base_url('assets/images/NEXUS-logo.png') ?>" alt="NEXUS" class="auth-brand-logo">

        <p class="auth-pill"><span class="auth-pill-tag">CICS</span> Centralized Digital Repository</p>

        <h1 class="auth-title">CICS<br>NEXUS</h1>

        <p class="auth-tagline"><?= $tagline ?></p>

        <ul class="auth-points">
            <li><i class="fa-solid fa-book-open" aria-hidden="true"></i> Reviewers, cheat sheets and templates</li>
            <li><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Every file checked by your Student Council</li>
            <li><i class="fa-solid fa-gift" aria-hidden="true"></i> Free for every CICS student</li>
        </ul>
    </div>
</section>
