<?php
/**
 * Like + Save (bookmark) buttons for one file (Student::presentFiles()).
 * Like: anyone, guests included (a guest's like is kept per browser). Small POST form;
 * student.js sends it in the background and updates the button.
 * Save: signed-in students only. Guests get a button that opens the "Sign in to save" warning
 * (layouts/student_layout #libSaveSignin); without JavaScript it is a plain link to sign in.
 *
 * @var array  $f          presentFiles() row (id, title, likes, liked, saved, likeUrl, saveUrl)
 * @var bool   $isLoggedIn
 * @var string $loginUrl
 */
$likeLabel = static fn (bool $on) => $on ? 'Unlike' : 'Like';
$saveLabel = static fn (bool $on) => $on ? 'Remove from saved' : 'Save';
?>
<div class="lib-react">
    <form method="post" action="<?= esc($f['likeUrl'], 'attr') ?>" data-react="like">
        <?= csrf_field() ?>
        <button type="submit" class="lib-react-btn is-like" aria-pressed="<?= $f['liked'] ? 'true' : 'false' ?>"
                aria-label="<?= esc($likeLabel($f['liked']) . ' ' . $f['title'], 'attr') ?>" title="<?= $likeLabel($f['liked']) ?>">
            <i class="<?= $f['liked'] ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
            <span class="lib-react-count" data-react-count><?= (int) $f['likes'] ?></span>
        </button>
    </form>
    <?php if ($isLoggedIn): ?>
        <form method="post" action="<?= esc($f['saveUrl'], 'attr') ?>" data-react="save">
            <?= csrf_field() ?>
            <button type="submit" class="lib-react-btn is-save" aria-pressed="<?= $f['saved'] ? 'true' : 'false' ?>"
                    aria-label="<?= esc($saveLabel($f['saved']) . ' ' . $f['title'], 'attr') ?>" title="<?= $saveLabel($f['saved']) ?>">
                <i class="<?= $f['saved'] ? 'fa-solid' : 'fa-regular' ?> fa-bookmark" aria-hidden="true"></i>
            </button>
        </form>
    <?php else: ?>
        <a href="<?= esc($loginUrl, 'attr') ?>" class="lib-react-btn is-save" data-save-signin
           data-title="<?= esc($f['title'], 'attr') ?>" title="Sign in to save"
           aria-label="Save <?= esc($f['title'], 'attr') ?> (you need to sign in)" aria-haspopup="dialog">
            <i class="fa-regular fa-bookmark" aria-hidden="true"></i>
        </a>
    <?php endif; ?>
</div>
