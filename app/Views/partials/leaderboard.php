<?php
/**
 * Top contributors board, shared by the student library (student/contributors) and the council
 * pages (contributors). Styles: assets/css/leaderboard.css (self-contained, works in both layouts).
 *
 * @var array $board Leaderboard::build() + tabUrl (page URL for the tabs) + canShare (show "Share notes")
 */
[
    'period' => $period, 'periods' => $periods, 'range' => $range, 'rows' => $rows, 'podium' => $podium,
    'mine' => $mine, 'showMine' => $showMine, 'topFiles' => $topFiles, 'stats' => $stats, 'points' => $points,
    'tabUrl' => $tabUrl, 'canShare' => $canShare,
] = $board;

$plural = static fn (int $n, string $one, string $many) => number_format($n) . ' ' . ($n === 1 ? $one : $many);
$trend  = static function (int $now, int $before, string $prevLabel): string {
    if ($now === $before) {
        return 'Same as ' . $prevLabel;
    }

    return ($now > $before ? '▲ ' : '▼ ') . number_format(abs($now - $before)) . ' vs ' . $prevLabel;
};
$medal = [1 => 'is-gold', 2 => 'is-silver', 3 => 'is-bronze'];
$when  = $period === 'week' ? 'this week' : 'this month';
$cards = [
    ['Files published',     'fa-solid fa-circle-check', 'is-green', 'files'],
    ['Active contributors', 'fa-solid fa-users',        'is-navy',  'contributors'],
    ['Hearts received',     'fa-solid fa-heart',        'is-pink',  'hearts'],
    ['Saves received',      'fa-solid fa-bookmark',     'is-blue',  'saves'],
];
?>
<div class="lb">
    <div class="lb-top">
        <p class="lb-range">
            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
            <?= esc($range['label']) ?> <span class="lb-muted">· compared with <?= esc($range['prevLabel']) ?></span>
        </p>
        <nav class="lb-tabs" aria-label="Period">
            <?php foreach ($periods as $key => $label): ?>
                <a href="<?= esc($tabUrl . ($key === 'week' ? '' : '?period=' . $key), 'attr') ?>"
                   class="lb-tab<?= $key === $period ? ' active' : '' ?>"<?= $key === $period ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>

    <section class="lb-stats" aria-label="<?= esc($periods[$period], 'attr') ?> at a glance">
        <?php foreach ($cards as [$label, $icon, $tone, $key]): [$now, $before] = $stats[$key]; ?>
            <article class="lb-stat <?= $tone ?>">
                <span class="lb-stat-icon" aria-hidden="true"><i class="<?= $icon ?>"></i></span>
                <div>
                    <h2 class="lb-stat-label"><?= esc($label) ?></h2>
                    <p class="lb-stat-value"><?= number_format($now) ?></p>
                    <p class="lb-stat-note<?= $now > $before ? ' is-up' : ($now < $before ? ' is-down' : '') ?>"><?= esc($trend($now, $before, $range['prevLabel'])) ?></p>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($showMine): ?>
        <!-- Where the signed-in student stands -->
        <section class="lb-me" aria-label="Your standing">
            <?php if ($mine !== null): ?>
                <span class="lb-me-rank" aria-hidden="true">#<?= $mine['rank'] ?></span>
                <div class="lb-me-text">
                    <p class="lb-me-title">You're <strong>#<?= $mine['rank'] ?></strong> of <?= $plural(count($rows), 'contributor', 'contributors') ?> with <strong><?= $plural($mine['points'], 'point', 'points') ?></strong></p>
                    <p class="lb-me-note">
                        <?= $plural($mine['files'], 'file', 'files') ?> published · <?= $plural($mine['hearts'], 'heart', 'hearts') ?> · <?= $plural($mine['saves'], 'save', 'saves') ?>
                        <?php if ($mine['rank'] === 1): ?>
                            · You're at the top. Keep it up!
                        <?php elseif ($mine['gap'] > 0): ?>
                            · <?= $plural($mine['gap'], 'point', 'points') ?> more to move up a place
                        <?php endif; ?>
                    </p>
                </div>
            <?php else: ?>
                <span class="lb-me-rank is-empty" aria-hidden="true"><i class="fa-solid fa-seedling"></i></span>
                <div class="lb-me-text">
                    <p class="lb-me-title">You're not on the board <?= $when ?> yet</p>
                    <p class="lb-me-note">Share your notes: every file that gets published earns <?= $plural($points['file'], 'point', 'points') ?>.</p>
                </div>
            <?php endif; ?>
            <?php if ($canShare): ?>
                <button type="button" class="lb-btn" data-share-open>
                    <i class="fa-solid fa-upload" aria-hidden="true"></i> Share notes
                </button>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php ob_start(); // "How points work": beside the ranking, or beside the empty state ?>
    <section class="lb-panel lb-how" aria-labelledby="lbHow">
        <header class="lb-panel-head">
            <h2 id="lbHow"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> How points work</h2>
        </header>
        <ul>
            <li><strong>+<?= $points['file'] ?></strong> for each file published</li>
            <li><strong>+<?= $points['save'] ?></strong> each time a student saves the file</li>
            <li><strong>+<?= $points['heart'] ?></strong> for each heart on the file</li>
        </ul>
        <p class="lb-muted">Only signed-in students' hearts and saves count, never a contributor's own. Council uploads don't count. The board starts over every Monday and on the 1st of each month.</p>
    </section>
    <?php $howPoints = ob_get_clean(); ?>

    <?php if ($rows === []): ?>
        <div class="lb-split">
            <div class="lb-empty">
                <i class="fa-solid fa-trophy" aria-hidden="true"></i>
                <p>No one is on the board <?= $when ?> yet.<?= $canShare ? ' Share your notes and be the first!' : '' ?></p>
            </div>
            <div class="lb-aside"><?= $howPoints ?></div>
        </div>
    <?php else: ?>
        <!-- Podium: the winner stands in the middle -->
        <section class="lb-podium" aria-label="Top three">
            <?php foreach ([1, 0, 2] as $i): if (! isset($podium[$i])) { continue; } $p = $podium[$i]; ?>
                <article class="lb-place <?= $medal[$p['rank']] ?? '' ?> lb-place-<?= $i + 1 ?><?= $p['isMe'] ? ' is-me' : '' ?>">
                    <span class="lb-medal" aria-hidden="true"><i class="fa-solid fa-medal"></i></span>
                    <span class="lb-avatar" aria-hidden="true"><?= esc($p['initials']) ?></span>
                    <h3 class="lb-place-name"><?= esc($p['name']) ?><?= $p['isMe'] ? ' <span class="lb-you">You</span>' : '' ?></h3>
                    <p class="lb-place-points"><?= number_format($p['points']) ?> <span>pts</span></p>
                    <p class="lb-place-meta"><?= $plural($p['files'], 'file', 'files') ?> · <?= number_format($p['hearts']) ?> ♥ · <?= $plural($p['saves'], 'save', 'saves') ?></p>
                    <div class="lb-step" aria-hidden="true"><span><?= $p['rank'] ?></span></div>
                    <p class="lb-sr">Place <?= $p['rank'] ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <div class="lb-split">
            <section class="lb-panel" aria-labelledby="lbRanking">
                <header class="lb-panel-head">
                    <h2 id="lbRanking"><i class="fa-solid fa-ranking-star" aria-hidden="true"></i> Ranking</h2>
                    <span class="lb-muted"><?= $plural(count($rows), 'contributor', 'contributors') ?></span>
                </header>
                <div class="lb-table-wrap">
                    <table class="lb-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Contributor</th>
                                <th scope="col" class="num">Files</th>
                                <th scope="col" class="num"><span class="lb-sr">Hearts</span><i class="fa-solid fa-heart" aria-hidden="true" title="Hearts"></i></th>
                                <th scope="col" class="num"><span class="lb-sr">Saves</span><i class="fa-solid fa-bookmark" aria-hidden="true" title="Saves"></i></th>
                                <th scope="col" class="num">Points</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr<?= $r['isMe'] ? ' class="is-me"' : '' ?>>
                                    <td><span class="lb-rank <?= $medal[$r['rank']] ?? '' ?>"><?= $r['rank'] ?></span></td>
                                    <td>
                                        <span class="lb-who">
                                            <span class="lb-avatar is-sm" aria-hidden="true"><?= esc($r['initials']) ?></span>
                                            <span>
                                                <?= esc($r['name']) ?><?= $r['isMe'] ? ' <span class="lb-you">You</span>' : '' ?>
                                                <?php if ($r['email'] !== ''): ?><small class="lb-email"><?= esc($r['email']) ?></small><?php endif; ?>
                                            </span>
                                        </span>
                                    </td>
                                    <td class="num"><?= number_format($r['files']) ?></td>
                                    <td class="num"><?= number_format($r['hearts']) ?></td>
                                    <td class="num"><?= number_format($r['saves']) ?></td>
                                    <td class="num"><strong><?= number_format($r['points']) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="lb-aside">
                <section class="lb-panel" aria-labelledby="lbLoved">
                    <header class="lb-panel-head">
                        <h2 id="lbLoved"><i class="fa-solid fa-fire" aria-hidden="true"></i> Most loved files</h2>
                    </header>
                    <?php if ($topFiles === []): ?>
                        <p class="lb-muted lb-none">No hearts or saves yet <?= $when ?>.</p>
                    <?php else: ?>
                        <ol class="lb-files">
                            <?php foreach ($topFiles as $f): ?>
                                <li>
                                    <a href="<?= esc($f['url'], 'attr') ?>" class="lb-file-title" target="_blank" rel="noopener"><?= esc($f['title']) ?></a>
                                    <span class="lb-file-meta">by <?= esc($f['by']) ?> · <?= number_format($f['hearts']) ?> ♥ · <?= $plural($f['saves'], 'save', 'saves') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </section>
                <?= $howPoints ?>
            </div>
        </div>
    <?php endif; ?>
</div>
