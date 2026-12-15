<?php
/** Tita's question page (ported from Amber's). Shown inside her site (Manager-only page) in a frame. */
require __DIR__ . '/_engine.php';
require __DIR__ . '/_page.php';
require_once AM_ENGINE . '/web/rsb_flags.php'; rf_apply_starter(); // starter set chosen in the Studio Desk

$k = (string) ($_REQUEST['k'] ?? '');
if (!hash_equals(am_page_key(), $k)) { http_response_code(403); am_page('Not available', '<p>This page is not available.</p>'); exit; }

$db = am_db();
$do = (string) ($_POST['do'] ?? 'start');
// resources-only mode: skip the question and just add shout-outs (from the page link ?only=res or the "Just add a resource" button)
$resOk = rf_on(rf_features(), 'shout_out'); // the Desk's Shout out switch
if (!$resOk && strncmp($do, 'res', 3) === 0) { $do = 'start'; }
$resOnly = $resOk && (($_GET['only'] ?? '') === 'res' || ($_POST['mode'] ?? '') === 'res' || $do === 'res_new');
$skipped = array_values(array_filter(array_map('intval', explode(',', (string) ($_POST['x'] ?? '')))));
$hidden = '<input type="hidden" name="k" value="' . am_h($k) . '"><input type="hidden" name="x" value="' . am_h(implode(',', $skipped)) . '">' . ($resOnly ? '<input type="hidden" name="mode" value="res">' : '');
$form = function (string $inner) use (&$hidden) { return '<form method="post" action="answer.php"' . (str_contains($inner, 'type="file"') ? ' enctype="multipart/form-data"' : '') . '>' . $hidden . $inner . '</form>'; };
// only the buttons that save something check the form; skip, done and the rest always go through, even with the answer box empty
$btn = fn(string $do, string $label, string $class) => '<button class="' . $class . '" name="do" value="' . $do . '"' . (in_array($do, ['answer', 'save', 'resource'], true) ? '' : ' formnovalidate') . '>' . am_h($label) . '</button>';

/** How many answers are banked, and how many days in a row Tita has answered. */
function kitty_stats(PDO $db): array {
    $banked = (int) $db->query("SELECT COUNT(*) FROM statements WHERE source='answer' AND status='approved'")->fetchColumn();
    $days = $db->query("SELECT DISTINCT date(created_at) d FROM statements WHERE source='answer' ORDER BY d DESC LIMIT 60")->fetchAll(PDO::FETCH_COLUMN);
    $streak = 0; $cursor = am_today();
    if ($days && $days[0] !== $cursor) { $cursor = date('Y-m-d', strtotime('-1 day')); } // today not answered yet still counts yesterday's run
    foreach ($days as $d) { if ($d === $cursor) { $streak++; $cursor = date('Y-m-d', strtotime($cursor . ' -1 day')); } else { break; } }
    $total = (int) $db->query("SELECT COUNT(*) FROM statements WHERE source='answer' AND status='posted' AND ig_media_id <> 'preview'")->fetchColumn();
    return ['banked' => $banked, 'streak' => $streak, 'posted' => $total];
}

function pills(PDO $db): string {
    $s = kitty_stats($db); $out = '';
    if ($s['banked'] > 0) { $out .= '<li>' . $s['banked'] . ' in the kitty</li>'; }
    if ($s['streak'] > 1) { $out .= '<li class="pink">' . $s['streak'] . ' days in a row</li>'; }
    if ($s['posted'] > 0) { $out .= '<li>' . $s['posted'] . ' of your answers posted</li>'; }
    return $out ? '<ul class="pills" aria-label="Your progress">' . $out . '</ul>' : '';
}

/** This morning's post, shown once posting is live. */
function last_post(): string {
    if (!am_cfg('live')) { return ''; }
    $p = json_decode((string) am_get('latest_post', '{}'), true);
    if (empty($p['image']) || ($p['date'] ?? '') !== am_today()) { return ''; }
    return '<div class="last"><img src="' . am_h($p['image']) . '" alt="' . am_h($p['alt'] ?? '') . '"><p><strong>This went out this morning</strong>' . am_h($p['text']) . '</p></div>';
}

function todays_question(PDO $db): ?array {
    if (am_get('today_question_date') !== am_today()) { return null; }
    $s = $db->prepare('SELECT * FROM questions WHERE id=?'); $s->execute([(int) am_get('today_question')]);
    $q = $s->fetch();
    if (!$q) { return null; }
    $a = $db->prepare("SELECT 1 FROM statements WHERE question_id=? AND date(created_at)=?"); $a->execute([$q['id'], am_today()]);
    return $a->fetchColumn() ? null : $q;
}

function show_question(array $q, bool $isToday, callable $form, callable $btn, string $error = '', string $text = ''): void {
    $body = '<h1>' . ($isToday ? "Today's question, for tomorrow's post" : 'One for the kitty') . '</h1>'
        . ($error ? '<p class="err" role="alert">' . am_h($error) . '</p>' : '')
        . '<p class="q" id="q">' . am_h($q['text']) . '</p>'
        . $form('<input type="hidden" name="qid" value="' . (int) $q['id'] . '">'
            . '<label for="t">Your answer</label><textarea id="t" name="text" maxlength="155" aria-describedby="h" required>' . am_h($text) . '</textarea>'
            . '<p class="hint" id="h"><span class="count" id="cnt" aria-hidden="true"></span>A sentence or two is perfect. Tip: tap the microphone on your keyboard and just say it.</p>'
            . '<div class="row">' . $btn('answer', 'Save my answer', 'go') . $btn('skip', 'Skip for now', 'alt') . $btn('done', "I'm done for now", 'quiet') . '</div>')
        . ($GLOBALS['resOk'] ? $form('<p class="hint" style="margin-top:14px">Only have a resource today? ' . $btn('res_new', 'Just add a resource', 'quiet') . '</p>') : '');
    $says = $isToday ? am_greeting() . ', Tita! Here is today\'s question.' : 'Here is another one. Take your time.';
    am_page('Daily question', $body, $isToday ? 'half_wave' : 'bust_thinking_smile', $says, pills(am_db()) . ($isToday ? last_post() : ''));
}

function show_preview(array $s, callable $form, callable $btn, string $note = ''): void {
    $body = '<h1>Here is the post</h1>' . ($note ? '<p class="note">' . am_h($note) . '</p>' : '')
        . '<img class="post" src="img/' . am_h($s['image']) . '" alt="' . am_h($s['alt']) . '">'
        . '<p class="said">' . am_h($s['text']) . '</p>'
        . $form('<input type="hidden" name="sid" value="' . (int) $s['id'] . '"><div class="row">'
            . $btn('approve', 'Approve', 'go') . $btn('edit', 'Edit my words', 'alt') . $btn('decline', "Don't post this", 'no') . '</div>');
    am_page('Preview', $body, 'bust_excited', 'Look at that! Here is your post.');
}

function show_more(string $note, callable $form, callable $btn, string $pose = 'half_wave', string $says = ''): void {
    am_page('Thank you', '<h1>' . am_h($note) . '</h1><p class="q">Want to answer a few more for later?</p>'
        . '<p>Extra answers go in the kitty and post on days you are busy.</p>'
        . $form('<div class="row">' . $btn('more', 'Yes, next question', 'go') . ($GLOBALS['resOk'] ? $btn('res_new', 'Add a resource', 'alt') : '') . $btn('done', "I'm done for now", 'quiet') . '</div>'),
        $pose, $says, pills(am_db()));
}

// ----- the daily resource -----

/** After a resource in resources-only mode: add another or finish. */
function show_res_more(string $note, callable $form, callable $btn, string $pose, string $says): void {
    $n = (int) am_db()->query("SELECT COUNT(*) FROM resources WHERE status='live'")->fetchColumn();
    am_page('Thank you', '<h1>' . am_h($note) . '</h1><p class="q">Want to add another?</p>'
        . '<p>Your homepage shows a different one each visit. You have ' . $n . ' now.</p>'
        . $form('<div class="row">' . $btn('res_new', 'Add another resource', 'go') . $btn('done', "I'm done for now", 'alt') . '</div>'),
        $pose, $says);
}

function resource_due(): bool { if (!$GLOBALS['resOk']) { return false; } return am_get('resource_asked_date') !== am_today(); }

function resource_row(int $id): ?array {
    am_res_table();
    $s = am_db()->prepare("SELECT * FROM resources WHERE id=? AND status IN ('draft','live')"); $s->execute([$id]);
    return $s->fetch() ?: null;
}

function resource_card(array $r, bool $logo): string {
    return '<div class="res">' . ($logo && $r['logo'] ? '<img src="img/' . am_h($r['logo']) . '" alt="' . am_h($r['name']) . ' logo">' : '')
        . '<p><strong>' . am_h($r['name']) . '</strong>' . ($r['why'] ? am_h($r['why']) . '<br>' : '')
        . ($r['url'] ? '<span>' . am_h(preg_replace('#^https?://(www\.)?#', '', rtrim($r['url'], '/'))) . '</span>' : '') . '</p></div>';
}

function show_resource_form(callable $form, callable $btn, string $error = '', array $v = [], string $says = ''): void {
    $id = (int) ($v['id'] ?? 0);
    $body = '<h1>' . ($GLOBALS['resOnly'] ? 'A resource to feature' : 'One more: a resource to feature') . '</h1>' . ($error ? '<p class="err" role="alert">' . am_h($error) . '</p>' : '')
        . '<p class="q">Who or what would you like to shout out on your website?</p>'
        . $form(($id ? '<input type="hidden" name="rid" value="' . $id . '">' : '')
            . '<label for="rn">Name</label><input class="f" id="rn" name="name" type="text" maxlength="80" required value="' . am_h($v['name'] ?? '') . '" placeholder="A group, book, website or program">'
            . '<label for="ru">Their website <span class="opt">(optional)</span></label><input class="f" id="ru" name="url" type="text" inputmode="url" autocapitalize="off" autocomplete="off" maxlength="200" value="' . am_h($v['url'] ?? '') . '" placeholder="example.org">'
            . '<label for="rw">Why you recommend it <span class="opt">(optional, one line)</span></label><input class="f" id="rw" name="why" type="text" maxlength="140" value="' . am_h($v['why'] ?? '') . '">'
            . '<label for="rl">Their logo <span class="opt">(optional)</span></label><input class="f" id="rl" name="logo_url" type="text" inputmode="url" autocapitalize="off" autocomplete="off" maxlength="300" placeholder="Paste a link to the logo">'
            . '<input class="f" name="logo_file" type="file" accept="image/*" aria-label="Or upload the logo" style="margin-top:6px">'
            . '<p class="hint">Paste a link to their logo or upload it. Leave it empty and I will look on their website, and show you before anything goes on your site.</p>'
            . '<div class="row">' . $btn('resource', 'Save this resource', 'go') . '</div>')
        . $form('<div class="row">' . $btn('res_skip', 'Skip for today', 'alt') . $btn('done', "I'm done for now", 'quiet') . '</div>');
    am_page('Resource', $body, 'bust_thinking_smile', $says ?: 'One more thing: who should we shout out?');
}

function show_resource_preview(array $r, callable $form, callable $btn): void {
    $hid = '<input type="hidden" name="rid" value="' . (int) $r['id'] . '">';
    $body = '<h1>Here is how it will look</h1>' . resource_card($r, true);
    if ($r['logo']) {
        $body .= '<p class="hint">Check the logo. Only show it if it is the right one and you are comfortable using it.</p>'
            . $form($hid . '<div class="row">' . $btn('res_ok', 'Looks good', 'go') . $btn('res_nologo', 'Use it without the logo', 'alt') . $btn('res_edit', 'Change it', 'alt') . $btn('res_drop', 'Never mind', 'no') . '</div>');
    } else {
        $body .= '<p class="hint">' . ($r['url'] ? 'I could not find a logo on their website, so it will show the name only.' : 'No website was given, so it will show the name only.') . '</p>'
            . $form($hid . '<div class="row">' . $btn('res_nologo', 'Looks good', 'go') . $btn('res_edit', 'Change it', 'alt') . $btn('res_drop', 'Never mind', 'no') . '</div>');
    }
    am_page('Resource preview', $body, 'bust_excited', 'Nice pick! Take a look.');
}

function own_statement(int $sid): ?array {
    $s = am_statement($sid);
    return ($s && $s['source'] === 'answer' && $s['status'] !== 'posted') ? $s : null;
}

function clean_text(string $t): string { return trim(preg_replace('/\s+/u', ' ', strip_tags($t))); }

try {
    switch ($do) {
        case 'answer':
            $s = $db->prepare('SELECT * FROM questions WHERE id=?'); $s->execute([(int) ($_POST['qid'] ?? 0)]);
            $q = $s->fetch();
            if (!$q) { throw new RuntimeException('That question could not be found.'); }
            $text = clean_text((string) ($_POST['text'] ?? ''));
            $today = todays_question($db);
            $isToday = $today && (int) $today['id'] === (int) $q['id'];
            if (mb_strlen($text) < 3) { show_question($q, (bool) $isToday, $form, $btn, 'Please write an answer, or skip this one.'); break; }
            if (mb_strlen($text) > 155) { show_question($q, (bool) $isToday, $form, $btn, 'That is a little long for a post. Please trim it to 155 characters.', $text); break; }
            $forDate = $isToday ? date('Y-m-d', strtotime('+1 day')) : null;
            $db->prepare("INSERT INTO statements (source, question_id, text, status, for_date, created_at) VALUES ('answer',?,?,'answered',?,?)")
                ->execute([$q['id'], $text, $forDate, am_now()]);
            $sid = (int) $db->lastInsertId();
            $db->prepare('UPDATE questions SET answered_at=?, asked_at=COALESCE(asked_at, ?) WHERE id=?')->execute([am_now(), am_now(), $q['id']]);
            am_log('answered', "statement $sid, question {$q['id']}");
            try { am_render_statement($sid); }
            catch (RuntimeException $e) {
                $db->prepare('DELETE FROM statements WHERE id=?')->execute([$sid]);
                show_question($q, (bool) $isToday, $form, $btn, 'That did not fit on the graphic. Could you shorten it a little?', $text); break;
            }
            show_preview(am_statement($sid), $form, $btn);
            break;
        case 'edit':
            $s = own_statement((int) ($_POST['sid'] ?? 0));
            if (!$s) { throw new RuntimeException('That post can no longer be changed.'); }
            am_page('Edit', '<h1>Edit your words</h1>' . $form('<input type="hidden" name="sid" value="' . (int) $s['id'] . '">'
                . '<label for="t">Your answer</label><textarea id="t" name="text" maxlength="155" aria-describedby="h" required>' . am_h($s['text']) . '</textarea>'
                . '<p class="hint" id="h"><span class="count" id="cnt" aria-hidden="true"></span>Change anything you like.</p>'
                . '<div class="row">' . $btn('save', 'Update the post', 'go') . '</div>'), 'bust_thinking_smile', 'Make it sound just like you.');
            break;
        case 'save':
            $s = own_statement((int) ($_POST['sid'] ?? 0));
            if (!$s) { throw new RuntimeException('That post can no longer be changed.'); }
            $text = clean_text((string) ($_POST['text'] ?? ''));
            if (mb_strlen($text) < 3 || mb_strlen($text) > 155) { show_preview($s, $form, $btn, 'Please keep it between a few words and 155 characters.'); break; }
            $db->prepare("UPDATE statements SET text=?, status='answered', approved_by=NULL, approved_at=NULL WHERE id=?")->execute([$text, $s['id']]);
            try { am_render_statement((int) $s['id']); show_preview(am_statement((int) $s['id']), $form, $btn, 'Updated.'); }
            catch (RuntimeException $e) {
                $db->prepare('UPDATE statements SET text=? WHERE id=?')->execute([$s['text'], $s['id']]);
                show_preview($s, $form, $btn, 'The new wording did not fit on the graphic, so the earlier version was kept.');
            }
            break;
        case 'approve':
        case 'decline':
            $s = own_statement((int) ($_POST['sid'] ?? 0));
            if (!$s) { throw new RuntimeException('That post can no longer be changed.'); }
            am_set_status((int) $s['id'], $do === 'approve' ? 'approved' : 'declined', 'tita');
            if ($do === 'approve') {
                $n = kitty_stats($db)['banked'];
                if (resource_due()) { show_resource_form($form, $btn, '', [], 'Approved! That makes ' . $n . ' in the kitty. One more thing...'); }
                else { show_more('Approved. Thank you!', $form, $btn, 'bust_cheering', 'Yes! That makes ' . $n . ' in the kitty.'); }
            } else {
                if (resource_due()) { show_resource_form($form, $btn, '', [], 'No problem, that one stays between us. One more thing...'); }
                else { show_more('Okay, that one will not be posted.', $form, $btn, 'bust_soft_smile', 'No problem. That one stays between us.'); }
            }
            break;
        case 'resource':
            am_res_table();
            $name = clean_text((string) ($_POST['name'] ?? ''));
            $why = clean_text((string) ($_POST['why'] ?? ''));
            $rawUrl = trim((string) ($_POST['url'] ?? ''));
            $url = $rawUrl === '' ? null : am_clean_url($rawUrl);
            $vals = ['id' => (int) ($_POST['rid'] ?? 0), 'name' => $name, 'url' => $rawUrl, 'why' => $why];
            if (mb_strlen($name) < 2 || mb_strlen($name) > 80) { show_resource_form($form, $btn, 'Please give the resource a name.', $vals); break; }
            if ($rawUrl !== '' && !$url) { show_resource_form($form, $btn, 'That website address does not look right. You can also leave it blank.', $vals); break; }
            if (mb_strlen($why) > 140) { show_resource_form($form, $btn, 'Please keep the reason to one short line.', $vals); break; }
            $old = $vals['id'] ? resource_row($vals['id']) : null;
            if ($old && $old['status'] === 'draft') {
                $db->prepare('UPDATE resources SET name=?, url=?, why=?, logo=NULL, show_logo=0 WHERE id=?')->execute([$name, $url, $why, $old['id']]);
                $rid = (int) $old['id'];
            } else {
                $db->prepare("INSERT INTO resources (name, url, why, status, created_at) VALUES (?,?,?,'draft',?)")->execute([$name, $url, $why, am_now()]);
                $rid = (int) $db->lastInsertId();
            }
            [$given, $lerr] = am_logo_given($rid, $_FILES['logo_file'] ?? null, (string) ($_POST['logo_url'] ?? ''));
            if ($given) { $db->prepare('UPDATE resources SET logo=? WHERE id=?')->execute([$given, $rid]); }
            elseif ($lerr) { am_log('logo-given', $lerr); }
            if (!$given && $url) {
                try { $logo = am_fetch_logo($rid, $url); } catch (Throwable $e) { $logo = null; am_log('logo-error', $e->getMessage()); }
                if ($logo) { $db->prepare('UPDATE resources SET logo=? WHERE id=?')->execute([$logo, $rid]); }
            }
            am_log('resource-draft', "resource $rid: $name");
            show_resource_preview(resource_row($rid), $form, $btn);
            break;
        case 'res_ok':
        case 'res_nologo':
            $r = resource_row((int) ($_POST['rid'] ?? 0));
            if (!$r) { throw new RuntimeException('That resource could not be found.'); }
            $db->prepare("UPDATE resources SET status='live', show_logo=?, confirmed_at=? WHERE id=?")->execute([$do === 'res_ok' && $r['logo'] ? 1 : 0, am_now(), $r['id']]);
            am_set('resource_asked_date', am_today());
            am_log('resource-live', "resource {$r['id']}: {$r['name']}");
            if ($resOnly) { show_res_more('Resource saved. Thank you!', $form, $btn, 'bust_cheering', 'Love it. ' . $r['name'] . ' is going on your site.'); break; }
            show_more('Resource saved. Thank you!', $form, $btn, 'bust_cheering', 'Love it. ' . $r['name'] . ' is going on your site.');
            break;
        case 'res_edit':
            $r = resource_row((int) ($_POST['rid'] ?? 0));
            if (!$r) { throw new RuntimeException('That resource could not be found.'); }
            $db->prepare("UPDATE resources SET status='draft' WHERE id=?")->execute([$r['id']]);
            show_resource_form($form, $btn, '', ['id' => $r['id'], 'name' => $r['name'], 'url' => $r['url'], 'why' => $r['why']], 'Fix anything you like.');
            break;
        case 'res_drop':
            $r = resource_row((int) ($_POST['rid'] ?? 0));
            if ($r) { $db->prepare("UPDATE resources SET status='removed' WHERE id=?")->execute([$r['id']]); }
            am_set('resource_asked_date', am_today());
            if ($resOnly) { show_res_more('Okay, that one is gone.', $form, $btn, 'bust_soft_smile', 'No problem at all.'); break; }
            show_more('Okay, no resource today.', $form, $btn, 'bust_soft_smile', 'No problem at all.');
            break;
        case 'res_new':
            show_resource_form($form, $btn, '', [], 'Who should we shout out?');
            break;
        case 'res_skip':
            am_set('resource_asked_date', am_today());
            if ($resOnly) { am_page('See you tomorrow', '<h1>All set</h1><p class="q">Thank you, Tita!</p><p>You can close this page.</p>', 'half_wave', 'Maybe next time.'); break; }
            show_more('No resource today. That is fine!', $form, $btn, 'half_wave', 'All good. Maybe tomorrow.');
            break;
        case 'skip':
            $qid = (int) ($_POST['qid'] ?? 0);
            $skipped[] = $qid;
            $hidden = '<input type="hidden" name="k" value="' . am_h($k) . '"><input type="hidden" name="x" value="' . am_h(implode(',', $skipped)) . '">' . ($resOnly ? '<input type="hidden" name="mode" value="res">' : '');
            $db->prepare('UPDATE questions SET asked_at=? WHERE id=?')->execute([am_now(), $qid]);
            am_log('skipped', "question $qid");
            if (resource_due()) { show_resource_form($form, $btn, '', [], 'No problem, we can skip that one. How about a resource?'); break; }
            // fall through to the next question
        case 'more':
            $q = am_next_question($skipped);
            if (!$q) { am_page('All done', '<h1>That is every question for now</h1><p>Thank you, Tita!</p>'); break; }
            show_question($q, false, $form, $btn);
            break;
        case 'done':
            // leaving from a question still offers the daily resource; leaving from the resource screen ends here
            if (!empty($_POST['qid']) && resource_due()) { show_resource_form($form, $btn, '', [], 'Before you go: who should we shout out?'); break; }
            am_page('See you tomorrow', '<h1>All set</h1><p class="q">Thank you, Tita. See you tomorrow!</p><p>You can close this page.</p>',
                'half_wave', 'Every answer helps a family or a teacher. Thank you!', pills($db) . last_post());
            break;
        default:
            if ($resOnly) { show_resource_form($form, $btn, '', [], am_greeting() . ', Tita! Who should we shout out?'); break; }
            $q = todays_question($db);
            if ($q) { show_question($q, true, $form, $btn); }
            else {
                $taken = am_get('today_question_date') === am_today();
                if ($taken && resource_due()) { show_resource_form($form, $btn); break; }
                if (!$taken && !in_array('ask', (array) am_cfg('jobs'), true)) { // no daily ask email for this client: offer the next banked question right away
                    $q2 = am_next_question($skipped);
                    if ($q2) { show_question($q2, false, $form, $btn); break; }
                }
                show_more($taken ? "Today's question is taken care of" : 'No question is waiting right now', $form, $btn, 'half_wave',
                    am_greeting() . ', Tita! ' . ($taken ? 'You are all caught up.' : 'Nothing is waiting, but you can bank a few.'));
            }
    }
} catch (Throwable $e) {
    am_log('page-error', $e->getMessage());
    am_page('Something went wrong', '<p class="err" role="alert">' . am_h($e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again in a moment.') . '</p>'
        . $form('<div class="row">' . $btn('start', 'Start over', 'go') . '</div>'));
}
