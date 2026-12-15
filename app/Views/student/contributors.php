<?= $this->extend('layouts/student_layout') ?>
<?php
/**
 * Top contributors (student library). The board itself is partials/leaderboard.php.
 *
 * @var array $board Leaderboard::build() + tabUrl + canShare
 */
?>

<?= $this->section('content') ?>
<?= view('partials/leaderboard', ['board' => $board]) ?>
<?= $this->endSection() ?>
