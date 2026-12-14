<?php

namespace Raydraws\Plugin\System\Dbrbdesk\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Raydraws\Plugin\System\Dbrbdesk\Flags;

/**
 * Studio Desk: the Studio Admin group's control room.
 * Clients message the studio from a chat widget (logged to #__dbrb_messages, emailed to the studio),
 * and the desk shows messages, client activity, site statuses, client tiers and notification settings,
 * both on the front-end profile page and at administrator/index.php?option=com_ajax&plugin=dbrbdesk&group=system&format=raw&task=desk
 */
final class Dbrbdesk extends CMSPlugin implements SubscriberInterface
{
    public const STUDIO = 'Studio Admin';
    private const TIERS = ['Potential', 'Interested', 'Ready', 'Client'];
    private const SETTINGS = ['n_message' => 1, 'n_signup' => 1, 'n_login' => 0, 'n_reply' => 1, 'n_down' => 1, 'n_stage' => 1, 'n_plugin' => 1];
    public const STAGES = ['Discovery', 'Onboarding', 'Send assets', 'Build', 'Review', 'Launch'];
    private const EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'svg', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'rtf', 'zip', 'ai', 'psd', 'eps', 'indd', 'mp3', 'wav', 'mp4', 'mov'];
    private const MAX_MB = 15;
    private const SEED = [
        ['Design by Ray Brown', 'https://designbyraybrown.com', 'mine'],
        ['Raymond S. Brown III', 'https://raymondsbrowniii.com', 'mine'],
        ['Raydraws', 'https://raydraws.com', 'mine'],
        ['Art by Ray Brown', 'https://artbyraybrown.com', 'mine'],
        ['Raysbeats', 'https://raysbeats.com', 'mine'],
        ['Rays-n-Jays', 'https://raysnjays.com', 'mine'],
        ['Shop', 'https://shop.raydraws.com', 'mine'],
        ["Tita's Treats", 'https://titastreats.com', 'client'],
        ['Beshert Group', 'https://thebeshertgroup.com', 'client'],
        ['Amber the Author', 'https://ambertheauthor.com', 'client'],
        ['The Lovecrafting Company', 'https://thelovecraftingcompany.com', 'client'],
        ['CGS Talent Partners', 'https://cgstalents.com', 'client'],
        ['25 Degrees of Stability', 'https://25degreesofstability.com', 'client'],
        ['Your Dreams to Reality', 'https://yourdreamstoreality.com', 'client'],
        ['Jamila Brown', 'https://jamilabrown.com', 'client'],
        ['Campaign Express', 'https://campaignsexpress.com', 'client'],
    ];

    private bool $tablesOk = false;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAjaxDbrbdesk'    => 'onAjax',
            'onUserAfterLogin'  => 'onLogin',
            'onUserAfterSave'   => 'onSave',
            'onAfterRender'     => 'onAfterRender',
        ];
    }

    private function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    private static function h($s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    /* ================= setup ================= */

    public function ensureTables(): void
    {
        if ($this->tablesOk) {
            return;
        }
        $db = $this->db();
        $db->setQuery('CREATE TABLE IF NOT EXISTS `#__dbrb_messages` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL,
            `sender` VARCHAR(10) NOT NULL DEFAULT \'client\',
            `body` TEXT NOT NULL,
            `page` VARCHAR(255) NOT NULL DEFAULT \'\',
            `created` DATETIME NOT NULL,
            `read_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`), KEY `user` (`user_id`, `created`)
        ) DEFAULT CHARSET=utf8mb4')->execute();
        $db->setQuery('CREATE TABLE IF NOT EXISTS `#__dbrb_sites` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(120) NOT NULL,
            `url` VARCHAR(255) NOT NULL,
            `kind` VARCHAR(10) NOT NULL DEFAULT \'client\',
            `user_id` INT NOT NULL DEFAULT 0,
            `code` INT NOT NULL DEFAULT 0,
            `ms` INT NOT NULL DEFAULT 0,
            `ssl_days` INT NULL DEFAULT NULL,
            `err` VARCHAR(255) NOT NULL DEFAULT \'\',
            `checked` DATETIME NULL DEFAULT NULL,
            `down_since` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) DEFAULT CHARSET=utf8mb4')->execute();
        if (!$db->setQuery("SHOW COLUMNS FROM `#__dbrb_messages` LIKE 'file'")->loadResult()) {
            $db->setQuery("ALTER TABLE `#__dbrb_messages` ADD `file` VARCHAR(64) NOT NULL DEFAULT '', ADD `fname` VARCHAR(190) NOT NULL DEFAULT '', ADD `fsize` INT NOT NULL DEFAULT 0, ADD `ftype` VARCHAR(100) NOT NULL DEFAULT ''")->execute();
        }
        $db->setQuery('CREATE TABLE IF NOT EXISTS `#__dbrb_projects` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL DEFAULT 0,
            `title` VARCHAR(160) NOT NULL,
            `stage` TINYINT NOT NULL DEFAULT 1,
            `site_url` VARCHAR(255) NOT NULL DEFAULT \'\',
            `note` VARCHAR(500) NOT NULL DEFAULT \'\',
            `due` DATE NULL DEFAULT NULL,
            `created` DATETIME NOT NULL,
            `updated` DATETIME NOT NULL,
            PRIMARY KEY (`id`), KEY `user` (`user_id`)
        ) DEFAULT CHARSET=utf8mb4')->execute();
        $db->setQuery('CREATE TABLE IF NOT EXISTS `#__dbrb_log` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT NOT NULL DEFAULT 0,
            `kind` VARCHAR(20) NOT NULL DEFAULT \'\',
            `what` VARCHAR(255) NOT NULL DEFAULT \'\',
            `created` DATETIME NOT NULL,
            PRIMARY KEY (`id`), KEY `created` (`created`)
        ) DEFAULT CHARSET=utf8mb4')->execute();
        if (!(int) $db->setQuery('SELECT COUNT(*) FROM `#__dbrb_sites`')->loadResult()) {
            foreach (self::SEED as [$n, $u, $k]) {
                $row = (object) ['name' => $n, 'url' => $u, 'kind' => $k];
                $db->insertObject('#__dbrb_sites', $row);
            }
        }
        $db->setQuery('CREATE TABLE IF NOT EXISTS `#__dbrb_flags` (
            `site_id` INT UNSIGNED NOT NULL,
            `feature` VARCHAR(40) NOT NULL,
            `enabled` TINYINT NOT NULL DEFAULT 0,
            `settings` TEXT NULL,
            `updated` DATETIME NOT NULL,
            `updated_by` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`site_id`, `feature`)
        ) DEFAULT CHARSET=utf8mb4')->execute();
        if (!$db->setQuery("SHOW COLUMNS FROM `#__dbrb_sites` LIKE 'secret'")->loadResult()) {
            $db->setQuery("ALTER TABLE `#__dbrb_sites` ADD `secret` VARCHAR(64) NOT NULL DEFAULT '', ADD `flags_pulled` DATETIME NULL DEFAULT NULL")->execute();
        }
        $this->tablesOk = true;
    }

    private function groupId(string $title): int
    {
        $db = $this->db();

        return (int) $db->setQuery('SELECT id FROM #__usergroups WHERE title = ' . $db->quote($title))->loadResult();
    }

    private function tierIds(): array
    {
        $db = $this->db();

        return array_map('intval', $db->setQuery(
            'SELECT title, id FROM #__usergroups WHERE title IN (' . implode(',', array_map([$db, 'quote'], self::TIERS)) . ')'
        )->loadAssocList('title', 'id') ?: []);
    }

    /** Creates the Studio Admin group (+ view level + backend dashboard card) the first time a Super User opens the desk. */
    public function ensureStudio(User $me): void
    {
        if (!$me->authorise('core.admin')) {
            return;
        }
        $db  = $this->db();
        $gid = $this->groupId(self::STUDIO);
        if (!$gid) {
            $parent = $db->setQuery('SELECT id, rgt FROM #__usergroups WHERE id = 2')->loadObject();
            if (!$parent) {
                return;
            }
            $r = (int) $parent->rgt;
            $db->setQuery('UPDATE #__usergroups SET rgt = rgt + 2 WHERE rgt >= ' . $r)->execute();
            $db->setQuery('UPDATE #__usergroups SET lft = lft + 2 WHERE lft > ' . $r)->execute();
            $g = (object) ['parent_id' => 2, 'lft' => $r, 'rgt' => $r + 1, 'title' => self::STUDIO];
            $db->insertObject('#__usergroups', $g, 'id');
            $gid = (int) $g->id;
            UserHelper::addUserToGroup((int) $me->id, $gid);
        }
        $lvl = $db->setQuery('SELECT id FROM #__viewlevels WHERE title = ' . $db->quote(self::STUDIO))->loadResult();
        if (!$lvl) {
            $v = (object) ['title' => self::STUDIO, 'ordering' => 0, 'rules' => json_encode([$gid, 8])];
            $db->insertObject('#__viewlevels', $v);
        }
        $mod = $db->setQuery("SELECT id FROM #__modules WHERE client_id = 1 AND module = 'mod_custom' AND title = " . $db->quote('Studio Desk'))->loadResult();
        if (!$mod) {
            $m = (object) [
                'title' => 'Studio Desk', 'note' => 'DBRB Studio Desk link', 'module' => 'mod_custom', 'position' => 'cpanel',
                'client_id' => 1, 'published' => 1, 'access' => 1, 'showtitle' => 1, 'language' => '*', 'ordering' => 0,
                'params' => '{"bootstrap_size":"6"}',
                'content' => '<p style="font-size:16px;margin:0 0 10px">Client messages, activity, site statuses and tiers.</p>'
                    . '<p style="margin:0"><a class="btn btn-primary" href="index.php?option=com_ajax&amp;plugin=dbrbdesk&amp;group=system&amp;format=raw&amp;task=desk">Open the Studio Desk</a></p>',
            ];
            $db->insertObject('#__modules', $m, 'id');
            $mm = (object) ['moduleid' => (int) $m->id, 'menuid' => 0];
            $db->insertObject('#__modules_menu', $mm);
        }
    }

    public function isStudio(?User $u = null): bool
    {
        $u = $u ?: $this->getApplication()->getIdentity();
        if (!$u || $u->guest) {
            return false;
        }
        if ($u->authorise('core.admin')) {
            return true;
        }
        $gid = $this->groupId(self::STUDIO);

        return $gid && \in_array($gid, array_map('intval', $u->getAuthorisedGroups()), true);
    }

    private function settings(): array
    {
        $out = [];
        foreach (self::SETTINGS as $k => $d) {
            $out[$k] = (int) $this->params->get($k, $d);
        }
        $out['notify_email'] = trim((string) $this->params->get('notify_email', ''));

        return $out;
    }

    private function saveSettings(array $s): void
    {
        $db  = $this->db();
        $cur = new Registry($db->setQuery("SELECT params FROM #__extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'dbrbdesk'")->loadResult() ?: '{}');
        foreach (self::SETTINGS as $k => $d) {
            $cur->set($k, empty($s[$k]) ? 0 : 1);
        }
        $email = trim((string) ($s['notify_email'] ?? ''));
        $cur->set('notify_email', filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '');
        $db->setQuery("UPDATE #__extensions SET params = " . $db->quote($cur->toString()) . " WHERE type = 'plugin' AND folder = 'system' AND element = 'dbrbdesk'")->execute();
        $this->params = $cur;
    }

    private function log(int $uid, string $kind, string $what): void
    {
        $row = (object) ['user_id' => $uid, 'kind' => $kind, 'what' => mb_substr($what, 0, 255), 'created' => Factory::getDate()->toSql()];
        $this->db()->insertObject('#__dbrb_log', $row);
    }

    private function setParam(string $k, $v): void
    {
        $db  = $this->db();
        $cur = new Registry($db->setQuery("SELECT params FROM #__extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'dbrbdesk'")->loadResult() ?: '{}');
        $cur->set($k, $v);
        $db->setQuery('UPDATE #__extensions SET params = ' . $db->quote($cur->toString()) . " WHERE type = 'plugin' AND folder = 'system' AND element = 'dbrbdesk'")->execute();
        $this->params->set($k, $v);
    }

    /**
     * Plugin-update report pushed by the update_sites.sh script (key-authenticated, no login).
     * Stores the latest run and emails when any site failed, was skipped or is behind.
     */
    private function pluginReport(string $raw): array
    {
        $in = json_decode($raw, true);
        if (!\is_array($in) || empty($in['sites']) || !\is_array($in['sites']) || \count($in['sites']) > 60) {
            return ['ok' => false, 'error' => 'report'];
        }
        $ok    = ['current', 'updated', 'behind', 'fail', 'skip'];
        $sites = [];
        foreach ($in['sites'] as $r) {
            $state   = (string) ($r['state'] ?? '');
            $sites[] = [
                'site'  => mb_substr(trim((string) ($r['site'] ?? '')), 0, 60),
                'state' => \in_array($state, $ok, true) ? $state : 'fail',
                'note'  => mb_substr(trim((string) ($r['note'] ?? '')), 0, 200),
            ];
        }
        $rep = ['ts' => Factory::getDate()->toSql(), 'sha' => mb_substr(preg_replace('/[^0-9a-f]/i', '', (string) ($in['sha'] ?? '')), 0, 16), 'apply' => !empty($in['apply']) ? 1 : 0, 'sites' => $sites];
        $this->setParam('plugin_status', json_encode($rep));
        $bad = array_filter($sites, fn ($x) => $x['state'] !== 'current' && $x['state'] !== 'updated');
        if ($bad && $this->params->get('n_plugin', 1)) {
            $lines = array_map(fn ($x) => self::h($x['site'] . ': ' . $x['state'] . ($x['note'] !== '' ? ' (' . $x['note'] . ')' : '')), $bad);
            $this->mail($this->notifyAddress(), 'Plugin update needs attention: ' . \count($bad) . ' site' . (\count($bad) === 1 ? '' : 's'), 'Some sites are not on the current page-editor plugin',
                '<p style="margin:0">' . implode('<br>', $lines) . '</p>', $this->deskUrls()['front'] . '#desk', 'Open the desk');
        }

        return ['ok' => true, 'stored' => \count($sites), 'attention' => \count($bad)];
    }

    private function pluginStatus(): ?array
    {
        $r = json_decode((string) $this->params->get('plugin_status', ''), true);

        return \is_array($r) ? $r : null;
    }

    private function summaryKey(): string
    {
        $k = (string) $this->params->get('summary_key', '');
        if (\strlen($k) < 32) {
            $k = bin2hex(random_bytes(20));
            $this->setParam('summary_key', $k);
        }

        return $k;
    }

    /* ---------- attachments ---------- */

    private function uploadDir(): string
    {
        $p = \dirname(JPATH_ROOT) . '/dbrb-uploads/' . basename(JPATH_ROOT);
        if (!is_dir($p)) {
            @mkdir($p, 0750, true);
        }
        if (is_dir($p) && is_writable($p)) {
            return $p;
        }
        $p = JPATH_ROOT . '/tmp/dbrb-uploads';
        if (!is_dir($p)) {
            @mkdir($p, 0750, true);
            @file_put_contents($p . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($p . '/index.html', '');
        }

        return $p;
    }

    /** Returns [] when nothing was attached, ['error' => ...] on a problem, else the file columns for the message row. */
    private function takeUpload(): array
    {
        $f = $this->getApplication()->getInput()->files->get('file', [], 'raw');
        if (!\is_array($f) || !isset($f['error']) || (int) $f['error'] === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        if ((int) $f['error'] === UPLOAD_ERR_INI_SIZE || (int) $f['error'] === UPLOAD_ERR_FORM_SIZE || (int) $f['size'] > self::MAX_MB * 1048576) {
            return ['error' => 'size'];
        }
        if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return ['error' => 'upload'];
        }
        $name = preg_replace('/[^\w.\- ()]+/u', '_', basename((string) $f['name'])) ?: 'file';
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!\in_array($ext, self::EXT, true)) {
            return ['error' => 'type'];
        }
        $dir   = $this->uploadDir();
        $store = bin2hex(random_bytes(16)) . '.bin';
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $store)) {
            return ['error' => 'upload'];
        }
        @chmod($dir . '/' . $store, 0640);
        $mime = '';
        if (\function_exists('finfo_open')) {
            $fi   = finfo_open(FILEINFO_MIME_TYPE);
            $mime = (string) finfo_file($fi, $dir . '/' . $store);
        }

        return ['file' => $store, 'fname' => mb_substr($name, 0, 190), 'fsize' => (int) $f['size'], 'ftype' => mb_substr($mime, 0, 100)];
    }

    private function sendFile(int $id, User $me): void
    {
        $m = $this->db()->setQuery('SELECT * FROM #__dbrb_messages WHERE id = ' . $id)->loadObject();
        if (!$m || $m->file === '' || (!$this->isStudio($me) && (int) $m->user_id !== (int) $me->id)) {
            $this->json(['ok' => false, 'error' => 'file']);
        }
        $path = $this->uploadDir() . '/' . basename($m->file);
        if (!is_file($path)) {
            $this->json(['ok' => false, 'error' => 'missing']);
        }
        $img = \in_array($m->ftype, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
        $app = $this->getApplication();
        $app->setHeader('Content-Type', $img ? $m->ftype : 'application/octet-stream', true);
        $app->setHeader('Content-Disposition', ($img ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', '\\'], '', $m->fname) . '"', true);
        $app->setHeader('Content-Length', (string) filesize($path), true);
        $app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $app->setHeader('Cache-Control', 'private, no-store', true);
        $app->sendHeaders();
        readfile($path);
        $app->close();
    }

    /* ---------- projects ---------- */

    public function projectsFor(int $uid): array
    {
        try {
            $this->ensureTables();

            return $this->db()->setQuery('SELECT id, title, stage, site_url, note, due, updated FROM #__dbrb_projects WHERE user_id = ' . $uid . ' ORDER BY stage < 6 DESC, updated DESC')->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function projects(): array
    {
        return $this->db()->setQuery('SELECT p.*, u.name, u.email FROM #__dbrb_projects p LEFT JOIN #__users u ON u.id = p.user_id ORDER BY p.stage = 6, p.updated DESC')->loadAssocList() ?: [];
    }

    private function projectSave(array $in): array
    {
        $db    = $this->db();
        $id    = (int) ($in['id'] ?? 0);
        $stage = max(1, min(\count(self::STAGES), (int) ($in['stage'] ?? 1)));
        $title = trim(mb_substr((string) ($in['title'] ?? ''), 0, 160));
        $url   = trim((string) ($in['site_url'] ?? ''));
        if ($url !== '' && !preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        $due   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['due'] ?? '')) ? $in['due'] : null;
        $now   = Factory::getDate()->toSql();
        $old   = $id ? $db->setQuery('SELECT * FROM #__dbrb_projects WHERE id = ' . $id)->loadObject() : null;
        if ($title === '' && $old) {
            $title = $old->title;
        }
        if ($title === '') {
            return ['ok' => false, 'error' => 'title'];
        }
        $row = (object) [
            'user_id' => (int) ($in['user_id'] ?? ($old->user_id ?? 0)), 'title' => $title, 'stage' => $stage,
            'site_url' => mb_substr($url, 0, 255), 'note' => trim(mb_substr((string) ($in['note'] ?? ''), 0, 500)), 'due' => $due, 'updated' => $now,
        ];
        if ($old) {
            $row->id = $id;
            $db->updateObject('#__dbrb_projects', $row, 'id', true);
        } else {
            $row->created = $now;
            $db->insertObject('#__dbrb_projects', $row, 'id');
            $this->log($row->user_id, 'project', 'New project "' . $title . '" at ' . self::STAGES[$stage - 1]);
        }
        if ($old && (int) $old->stage !== $stage) {
            $this->log($row->user_id, 'stage', '"' . $title . '" moved to ' . self::STAGES[$stage - 1]);
            $u = $row->user_id ? Factory::getUser($row->user_id) : null;
            if ($this->params->get('n_stage', 1) && $u && $u->id && $u->email && $stage > (int) $old->stage) {
                $first = explode(' ', trim($u->name))[0] ?: 'there';
                $this->mail($u->email, $title . ': now at ' . self::STAGES[$stage - 1], 'Hi ' . $first . ', your project moved forward',
                    '<p style="margin:0 0 12px"><b>' . self::h($title) . '</b> is now at <b>' . self::h(self::STAGES[$stage - 1]) . '</b> (step ' . $stage . ' of ' . \count(self::STAGES) . ').</p>'
                    . ($row->note !== '' ? '<p style="margin:0 0 12px;background:#E5D8C3;border-left:4px solid #EE4B25;padding:12px 14px">' . self::h($row->note) . '</p>' : '')
                    . '<p style="margin:0;font-size:14px">You can see every step on your profile page.</p>',
                    $this->deskUrls()['front'], 'See my project', $this->notifyAddress());
            }
        }

        return ['ok' => true, 'projects' => $this->projects()];
    }

    /* ---------- daily summary (for the morning update script) ---------- */

    private function summary(): array
    {
        $db    = $this->db();
        $since = Factory::getDate('-24 hours')->toSql();
        $q     = fn ($sql) => $db->setQuery($sql)->loadAssocList() ?: [];
        $est   = [];
        try {
            $est = $q('SELECT e.created, e.head, e.total, u.name FROM #__dbrb_estimates e LEFT JOIN #__users u ON u.id = e.user_id WHERE e.created > ' . $db->quote($since));
        } catch (\Throwable $e) {
        }

        return [
            'ok'        => true,
            'since'     => $since,
            'unread'    => (int) $db->setQuery("SELECT COUNT(*) FROM #__dbrb_messages WHERE sender = 'client' AND read_at IS NULL")->loadResult(),
            'messages'  => $q("SELECT m.created, u.name, LEFT(m.body, 140) body, m.fname FROM #__dbrb_messages m LEFT JOIN #__users u ON u.id = m.user_id WHERE m.sender = 'client' AND m.created > " . $db->quote($since) . ' ORDER BY m.created'),
            'new_users' => $q('SELECT u.name, u.registerDate FROM #__users u WHERE u.registerDate > ' . $db->quote($since)),
            'estimates' => $est,
            'projects'  => $q('SELECT created, what FROM #__dbrb_log WHERE created > ' . $db->quote($since) . " AND kind IN ('stage','project') ORDER BY created"),
            'open'      => $q('SELECT p.title, p.stage, p.due, u.name FROM #__dbrb_projects p LEFT JOIN #__users u ON u.id = p.user_id WHERE p.stage < 6 ORDER BY p.due IS NULL, p.due'),
            'sites_down'=> $q('SELECT name, url, code, down_since FROM #__dbrb_sites WHERE down_since IS NOT NULL'),
            'desk'      => $this->deskUrls()['back'],
        ];
    }

    private function summaryText(array $s): string
    {
        $L   = ['Studio Desk, last 24 hours'];
        $L[] = 'Unread messages: ' . $s['unread'];
        foreach ($s['messages'] as $m) {
            $L[] = '  - ' . $m['name'] . ': ' . preg_replace('/\s+/', ' ', $m['body']) . ($m['fname'] ? ' [file: ' . $m['fname'] . ']' : '');
        }
        if ($s['new_users']) {
            $L[] = 'New accounts: ' . implode(', ', array_column($s['new_users'], 'name'));
        }
        foreach ($s['estimates'] as $e) {
            $L[] = 'Estimate: ' . ($e['name'] ?: 'Someone') . ' ' . $e['head'] . ' ' . $e['total'];
        }
        foreach ($s['projects'] as $p) {
            $L[] = 'Project: ' . $p['what'];
        }
        if ($s['open']) {
            $L[] = 'Open projects:';
            foreach ($s['open'] as $p) {
                $L[] = '  - ' . $p['title'] . ' (' . ($p['name'] ?: 'no client') . '): ' . self::STAGES[max(0, (int) $p['stage'] - 1)] . ($p['due'] ? ', due ' . $p['due'] : '');
            }
        }
        $L[] = $s['sites_down'] ? 'Sites down: ' . implode(', ', array_column($s['sites_down'], 'name')) : 'All tracked sites up at last check.';
        $L[] = 'Desk: ' . $s['desk'];

        return implode("\n", $L);
    }

    /* ================= mail ================= */

    private function notifyAddress(): string
    {
        $to = trim((string) $this->params->get('notify_email', ''));

        return $to !== '' ? $to : (string) $this->getApplication()->get('mailfrom');
    }

    private function mail(string $to, string $subject, string $title, string $bodyHtml, string $btnUrl = '', string $btnText = '', string $replyTo = ''): bool
    {
        try {
            $app  = $this->getApplication();
            $from = (string) $app->get('mailfrom');
            $name = (string) $app->get('fromname');
            $html = '<div style="background:#E5D8C3;padding:28px 14px;font:16px/1.55 Arial,sans-serif;color:#2E1D0B">'
                . '<div style="max-width:560px;margin:0 auto;background:#F3EADB;border:2px solid #2E1D0B;border-radius:0 0 0 22px;padding:26px">'
                . '<p style="margin:0 0 6px;font:700 11px/1 Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#C4421A">Design by Ray Brown</p>'
                . '<h1 style="margin:0 0 16px;font:700 24px/1.15 Arial,sans-serif">' . self::h($title) . '</h1>' . $bodyHtml
                . ($btnUrl ? '<p style="margin:22px 0 0"><a href="' . self::h($btnUrl) . '" style="display:inline-block;background:#EE4B25;color:#2E1D0B;border:2px solid #2E1D0B;border-radius:0 0 0 14px;padding:12px 22px;font:700 13px/1 Arial,sans-serif;letter-spacing:.08em;text-transform:uppercase;text-decoration:none">' . self::h($btnText) . '</a></p>' : '')
                . '</div></div>';
            $m = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $m->setSender([$from, $name]);
            $m->addRecipient($to);
            $m->addReplyTo($replyTo !== '' ? $replyTo : $from);
            $m->setSubject($subject);
            $m->isHtml(true);
            $m->setBody($html);
            $m->AltBody = trim(strip_tags(str_replace(['<br>', '</p>'], "\n", $bodyHtml))) . ($btnUrl ? "\n\n" . $btnUrl : '');

            return (bool) $m->Send();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function deskUrls(): array
    {
        $root = Uri::root();

        return [
            'front' => $root . 'index.php?option=com_users&view=profile',
            'back'  => $root . 'administrator/index.php?option=com_ajax&plugin=dbrbdesk&group=system&format=raw&task=desk',
        ];
    }

    /* ================= user events ================= */

    private static function arg($event, string $name, int $pos)
    {
        $a = method_exists($event, 'getArguments') ? $event->getArguments() : [];

        return $a[$name] ?? $a[$pos] ?? null;
    }

    private function isTierUser(int $uid): bool
    {
        $ids = $this->tierIds();

        return $ids && array_intersect(array_map('intval', UserHelper::getUserGroups($uid)), $ids);
    }

    public function onLogin($event): void
    {
        try {
            $opts = self::arg($event, 'options', 0) ?: [];
            $u    = $opts['user'] ?? null;
            if (!$u instanceof User || !$this->getApplication()->isClient('site') || !$this->params->get('n_login', 0)) {
                return;
            }
            if ($this->isStudio($u) || !$this->isTierUser((int) $u->id)) {
                return;
            }
            $this->mail($this->notifyAddress(), $u->name . ' logged in', $u->name . ' just logged in',
                '<p style="margin:0">' . self::h($u->name) . ' (' . self::h($u->email) . ') signed in to the client area.</p>',
                $this->deskUrls()['front'], 'Open the desk');
        } catch (\Throwable $e) {
        }
    }

    public function onSave($event): void
    {
        try {
            $user  = self::arg($event, 'subject', 0);
            $isNew = (bool) self::arg($event, 'isNew', 1);
            $ok    = (bool) self::arg($event, 'savingResult', 2);
            $app   = $this->getApplication();
            if (!$isNew || !$ok || !\is_array($user) || !$app->isClient('site') || !$this->params->get('n_signup', 1)) {
                return;
            }
            $in = $app->getInput();
            if ($in->getCmd('option') === 'com_ajax' && $in->getCmd('plugin') === 'dbrbestimate') {
                return; // the estimate email already covers it
            }
            $this->mail($this->notifyAddress(), 'New account: ' . ($user['name'] ?? ''), 'Someone new signed up',
                '<p style="margin:0">' . self::h($user['name'] ?? '') . ' (' . self::h($user['email'] ?? '') . ') created an account on designbyraybrown.com.</p>',
                $this->deskUrls()['front'], 'Open the desk');
        } catch (\Throwable $e) {
        }
    }

    /* ================= chat widget on every front-end page ================= */

    public function onAfterRender(): void
    {
        $app = $this->getApplication();
        if (!$app->isClient('site')) {
            return;
        }
        $user = $app->getIdentity();
        if (!$user || $user->guest || $app->getDocument()->getType() !== 'html' || $app->getInput()->getCmd('tmpl') === 'component') {
            return;
        }
        try {
            $this->ensureTables();
            $db   = $this->db();
            $body = $app->getBody();
            if (stripos($body, '</body>') === false) {
                return;
            }
            $profile = self::h(\Joomla\CMS\Router\Route::_('index.php?option=com_users&view=profile'));
            if ($this->isStudio($user)) {
                $n    = (int) $db->setQuery("SELECT COUNT(*) FROM #__dbrb_messages WHERE sender = 'client' AND read_at IS NULL")->loadResult();
                $html = '<a class="dbw-fab" href="' . $profile . '#desk" title="Studio Desk">Desk' . ($n ? '<b>' . $n . '</b>' : '') . '</a>';
            } else {
                $n    = (int) $db->setQuery("SELECT COUNT(*) FROM #__dbrb_messages WHERE sender = 'studio' AND read_at IS NULL AND user_id = " . (int) $user->id)->loadResult();
                $html = $this->widget($n);
            }
            $app->setBody(str_ireplace('</body>', $html . $this->widgetCss() . '</body>', $body));
        } catch (\Throwable $e) {
        }
    }

    private function ajaxBase(): string
    {
        return ($this->getApplication()->isClient('administrator') ? Uri::base(true) : Uri::root(true)) . '/index.php?option=com_ajax&plugin=dbrbdesk&group=system&format=raw';
    }

    private function widgetCss(): string
    {
        return '<style>
.dbw-fab{position:fixed;right:18px;bottom:18px;z-index:9990;display:flex;align-items:center;gap:8px;min-height:50px;padding:0 20px;background:var(--fill,#EE4B25);color:var(--onfill,#2E1D0B)!important;border:2px solid var(--ink,#2E1D0B);border-radius:0 0 0 18px;font:700 13px/1 var(--body,Inter,sans-serif);letter-spacing:.08em;text-transform:uppercase;text-decoration:none!important;cursor:pointer;box-shadow:6px 7px 0 rgba(46,26,5,.18)}
.dbw-fab b{min-width:22px;height:22px;padding:0 6px;display:inline-flex;align-items:center;justify-content:center;background:var(--ink,#2E1D0B);color:var(--bg,#E5D8C3);border-radius:11px;font-size:12px;letter-spacing:0}
.dbw-panel{position:fixed;right:18px;bottom:80px;z-index:9991;width:min(380px,calc(100vw - 24px));height:min(520px,calc(100vh - 110px));display:none;flex-direction:column;background:var(--card,#F3EADB);color:var(--ink,#2E1D0B);border:2px solid var(--ink,#2E1D0B);border-radius:0 0 0 22px;box-shadow:10px 12px 0 rgba(46,26,5,.18);font:400 15px/1.45 var(--body,Inter,sans-serif)}
.dbw-panel.is-open{display:flex}
.dbw-head{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:2px solid var(--ink,#2E1D0B)}
.dbw-head strong{font:400 22px/1 var(--display,Anton,Impact,sans-serif);text-transform:uppercase}
.dbw-head small{display:block;font-size:12px;opacity:.75;margin-top:4px}
.dbw-x{background:none;border:0;font-size:26px;line-height:1;cursor:pointer;color:inherit}
.dbw-list{flex:1;overflow:auto;padding:14px;display:flex;flex-direction:column;gap:10px}
.dbw-m{max-width:84%;padding:9px 12px;border:2px solid var(--ink,#2E1D0B);border-radius:0 0 0 12px;white-space:pre-wrap;overflow-wrap:anywhere}
.dbw-m--me{align-self:flex-end;background:var(--fill,#EE4B25);color:var(--onfill,#2E1D0B)}
.dbw-m--them{align-self:flex-start;background:var(--bg,#E5D8C3)}
.dbw-m time{display:block;font-size:11px;opacity:.7;margin-top:4px}
.dbw-empty{opacity:.75;font-size:14px}
.dbw-form{display:flex;gap:8px;padding:12px;border-top:2px solid var(--ink,#2E1D0B)}
.dbw-form textarea{flex:1;min-height:46px;max-height:140px;resize:vertical;padding:10px;border:2px solid var(--ink,#2E1D0B);border-radius:0;background:var(--bg,#E5D8C3);color:inherit;font:inherit}
.dbw-form button{padding:0 16px;border:2px solid var(--ink,#2E1D0B);background:var(--ink,#2E1D0B);color:var(--bg,#E5D8C3);border-radius:0 0 0 12px;font:700 12px/1 var(--body,Inter,sans-serif);letter-spacing:.08em;text-transform:uppercase;cursor:pointer}
.dbw-form button[disabled]{opacity:.5}
.dbw-clip{display:flex;align-items:center;justify-content:center;width:40px;border:2px solid var(--ink,#2E1D0B);background:var(--bg,#E5D8C3);cursor:pointer;font-size:18px}
.dbw-fn{margin:0;padding:6px 12px;font-size:13px;border-top:1px solid var(--line,#BFA77E)}
.dbw-fn button{background:none;border:0;color:inherit;text-decoration:underline;cursor:pointer;font:inherit}
.dbw-file{display:block;margin-top:6px;font-weight:700;color:inherit!important;text-decoration:underline}
@media print{.dbw-fab,.dbw-panel{display:none!important}}
</style>';
    }

    private function widget(int $unread): string
    {
        $cfg = json_encode(['base' => $this->ajaxBase(), 'token' => Session::getFormToken()]);

        return '<button type="button" class="dbw-fab" aria-controls="dbw-panel" aria-expanded="false">Message Ray' . ($unread ? '<b>' . $unread . '</b>' : '') . '</button>'
            . '<section class="dbw-panel" id="dbw-panel" role="dialog" aria-label="Message Ray">'
            . '<div class="dbw-head"><div><strong>Message Ray</strong><small>Replies show here and in your email.</small></div><button type="button" class="dbw-x" aria-label="Close">&times;</button></div>'
            . '<div class="dbw-list" aria-live="polite"><p class="dbw-empty">Loading…</p></div>'
            . '<p class="dbw-fn" hidden></p><form class="dbw-form"><label class="dbw-clip" title="Attach a file (up to ' . self::MAX_MB . ' MB)"><input type="file" name="file" hidden><span aria-hidden="true">📎</span><span class="sr-only visually-hidden">Attach a file</span></label><textarea name="body" maxlength="2000" placeholder="Type your message…" aria-label="Your message"></textarea><button type="submit">Send</button></form>'
            . '</section>'
            . '<script>(function(){var C=' . $cfg . ',fab=document.querySelector(".dbw-fab"),p=document.getElementById("dbw-panel"),L=p.querySelector(".dbw-list"),F=p.querySelector("form"),T=F.querySelector("textarea"),B=F.querySelector("button[type=submit]"),FI=F.querySelector("input[type=file]"),FN=p.querySelector(".dbw-fn"),MAX=' . self::MAX_MB . ',timer;'
            . 'function clr(){FI.value="";FN.hidden=true}FI.addEventListener("change",function(){var f=FI.files[0];if(!f){clr();return}if(f.size>MAX*1048576){alert("That file is over "+MAX+" MB. Email bigger files to info@designbyraybrown.com or share a link.");clr();return}FN.hidden=false;FN.textContent="Attaching: "+f.name+" ";var x=document.createElement("button");x.type="button";x.textContent="remove";x.onclick=clr;FN.appendChild(x)});'
            . 'function fmt(s){var d=new Date(s.replace(" ","T")+"Z");return d.toLocaleString([], {month:"short",day:"numeric",hour:"numeric",minute:"2-digit"})}'
            . 'function draw(r){if(!r||!r.ok)return;L.innerHTML="";if(!r.messages.length){L.innerHTML="<p class=\"dbw-empty\">Questions, changes or files to send? Write here and I will get back to you, usually the same day.</p>";}'
            . 'r.messages.forEach(function(m){var d=document.createElement("div");d.className="dbw-m dbw-m--"+(m.sender==="client"?"me":"them");d.textContent=m.body;if(m.fname){var a=document.createElement("a");a.className="dbw-file";a.href=C.base+"&task=file&id="+m.id;a.target="_blank";a.rel="noopener";a.textContent="📎 "+m.fname;d.appendChild(a)}var t=document.createElement("time");t.textContent=(m.sender==="client"?"You":"Ray")+" · "+fmt(m.created);d.appendChild(t);L.appendChild(d)});L.scrollTop=L.scrollHeight;var b=fab.querySelector("b");if(b)b.remove();}'
            . 'function load(){fetch(C.base+"&task=thread",{credentials:"same-origin"}).then(function(r){return r.json()}).then(draw).catch(function(){})}'
            . 'function open(o){p.classList.toggle("is-open",o);fab.setAttribute("aria-expanded",o);clearInterval(timer);if(o){load();timer=setInterval(load,20000);T.focus()}}'
            . 'fab.addEventListener("click",function(){open(!p.classList.contains("is-open"))});p.querySelector(".dbw-x").addEventListener("click",function(){open(false)});'
            . 'F.addEventListener("submit",function(e){e.preventDefault();var v=T.value.trim(),f=FI.files[0];if(!v&&!f)return;B.disabled=true;var fd=new FormData();fd.append("body",v);if(f)fd.append("file",f);fd.append("page",location.pathname);fd.append(C.token,"1");'
            . 'fetch(C.base+"&task=send",{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(r){B.disabled=false;if(r.ok){T.value="";clr();draw(r)}else{alert({limit:"That is a lot of messages in a short time. Try again a little later, or call (216) 849-6372.",size:"That file is over "+MAX+" MB.",type:"That kind of file cannot be sent here. Images, PDFs, Office files, ZIPs, design files and audio or video work."}[r.error]||"That did not send. Please try again.")}}).catch(function(){B.disabled=false;alert("That did not send. Please try again.")})});'
            . 'T.addEventListener("keydown",function(e){if(e.key==="Enter"&&(e.metaKey||e.ctrlKey))F.requestSubmit()});'
            . 'if(location.hash==="#message")open(true);})();</script>';
    }

    /* ================= ajax ================= */

    private function json(array $data): void
    {
        $app = $this->getApplication();
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        $app->sendHeaders();
        echo json_encode($data);
        $app->close();
    }

    private function html(string $html): void
    {
        $app = $this->getApplication();
        $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        $app->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        $app->sendHeaders();
        echo $html;
        $app->close();
    }

    private static function cleanBody(string $s): string
    {
        $s = preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $s)) ?? '';

        return mb_substr(trim($s), 0, 2000);
    }

    public function onAjax($event): void
    {
        $app  = $this->getApplication();
        $in   = $app->getInput();
        $task = $in->getCmd('task', '');
        $me   = $app->getIdentity();

        try {
            $this->ensureTables();
            if ($task === 'summary') {
                $k = (string) $in->getString('key', '');
                if (\strlen($k) < 32 || !hash_equals($this->summaryKey(), $k)) {
                    $this->json(['ok' => false, 'error' => 'key']);
                }
                $s = $this->summary();
                if ($in->getCmd('as') === 'text') {
                    $app->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
                    $app->sendHeaders();
                    echo $this->summaryText($s);
                    $app->close();
                }
                $this->json($s);
            }
            if ($task === 'plugin_status') {
                $k = (string) $in->post->getString('key', '');
                if ($in->getMethod() !== 'POST' || \strlen($k) < 32 || !hash_equals($this->summaryKey(), $k)) {
                    $this->json(['ok' => false, 'error' => 'key']);
                }
                $this->json($this->pluginReport((string) $in->post->getRaw('report', '')));
            }
            if ($task === 'flags') {
                $this->json($this->flagsPublic((int) $in->getInt('site'), (int) $in->getInt('ts'), (string) $in->getString('sig', '')));
            }
            $post = $in->getMethod() === 'POST';
            if ($post && !Session::checkToken('post')) {
                $this->json(['ok' => false, 'error' => 'token']);
            }
            if (!$me || $me->guest) {
                $task === 'desk' ? $this->html($this->page('<p>Sign in to the administrator to open the Studio Desk.</p>')) : $this->json(['ok' => false, 'error' => 'login']);
            }

            // client side
            if ($task === 'thread') {
                $this->json($this->thread((int) $me->id, 'client'));
            }
            if ($task === 'send' && $post) {
                $this->json($this->clientSend($me, $in->post->getRaw('body', ''), $in->post->getString('page', '')));
            }
            if ($task === 'file') {
                $this->sendFile($in->getInt('id'), $me);
            }

            // studio side
            if (!$this->isStudio($me)) {
                $task === 'desk' ? $this->html($this->page('<p>This desk is for the Studio Admin group.</p>')) : $this->json(['ok' => false, 'error' => 'studio']);
            }
            $this->ensureStudio($me);
            switch ($task) {
                case 'desk':
                    $this->html($this->page($this->deskHtml(true)));
                case 'data':
                    $this->json($this->deskData());
                case 'convo':
                    $this->json($this->thread($in->getInt('u'), 'studio'));
                case 'reply':
                    if ($post) {
                        $this->json($this->studioReply($in->post->getInt('u'), $in->post->getRaw('body', '')));
                    }
                    break;
                case 'check':
                    $this->json(['ok' => true, 'sites' => $this->checkSites()]);
                case 'site_add':
                    if ($post) {
                        $this->json($this->siteAdd($in->post->getString('name', ''), $in->post->getString('url', ''), $in->post->getCmd('kind', 'client'), $in->post->getInt('user_id')));
                    }
                    break;
                case 'proj_save':
                    if ($post) {
                        $this->json($this->projectSave($in->post->getArray()));
                    }
                    break;
                case 'proj_del':
                    if ($post) {
                        $this->db()->setQuery('DELETE FROM #__dbrb_projects WHERE id = ' . $in->post->getInt('id'))->execute();
                        $this->json(['ok' => true, 'projects' => $this->projects()]);
                    }
                    break;
                case 'summary_url':
                    $this->json(['ok' => true, 'url' => Uri::root() . 'index.php?option=com_ajax&plugin=dbrbdesk&group=system&format=raw&task=summary&as=text&key=' . $this->summaryKey()]);
                case 'flag_set':
                    if ($post) {
                        $this->json($this->flagSet($in->post->getInt('site'), $in->post->getCmd('feature', ''), $in->post->getInt('on') === 1, (int) $me->id));
                    }
                    break;
                case 'flag_save':
                    if ($post) {
                        $this->json($this->flagSave($in->post->getInt('site'), (array) json_decode((string) $in->post->getRaw('flags', '{}'), true), (array) json_decode((string) $in->post->getRaw('settings', '{}'), true), (int) $me->id));
                    }
                    break;
                case 'flag_preset':
                    if ($post) {
                        $this->json($this->flagPreset($in->post->getInt('site'), $in->post->getCmd('name', ''), (int) $me->id));
                    }
                    break;
                case 'flag_secret':
                    if ($post) {
                        $id = $in->post->getInt('site');
                        $this->json($this->siteRow($id) ? ['ok' => true, 'site' => $id, 'secret' => $this->siteSecret($id)] : ['ok' => false, 'error' => 'site']);
                    }
                    break;
                case 'site_del':
                    if ($post) {
                        $this->db()->setQuery('DELETE FROM #__dbrb_sites WHERE id = ' . $in->post->getInt('id'))->execute();
                        $this->json(['ok' => true]);
                    }
                    break;
                case 'tier':
                    if ($post) {
                        $this->json($this->setTier($in->post->getInt('u'), $in->post->getString('to', '')));
                    }
                    break;
                case 'settings':
                    if ($post) {
                        $this->saveSettings($in->post->getArray());
                        $this->json(['ok' => true, 'settings' => $this->settings()]);
                    }
                    break;
            }
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => 'server']);
        }
        $this->json(['ok' => false, 'error' => 'task']);
    }

    private function thread(int $uid, string $viewer): array
    {
        $db = $this->db();
        if (!$uid) {
            return ['ok' => false, 'error' => 'user'];
        }
        $other = $viewer === 'client' ? 'studio' : 'client';
        $db->setQuery('UPDATE #__dbrb_messages SET read_at = ' . $db->quote(Factory::getDate()->toSql()) . ' WHERE read_at IS NULL AND user_id = ' . $uid . ' AND sender = ' . $db->quote($other))->execute();
        $rows = $db->setQuery('SELECT id, sender, body, created, read_at, fname, fsize FROM #__dbrb_messages WHERE user_id = ' . $uid . ' ORDER BY created ASC, id ASC LIMIT 300')->loadAssocList();

        return ['ok' => true, 'messages' => $rows ?: []];
    }

    private function clientSend(User $me, string $raw, string $page): array
    {
        $body = self::cleanBody($raw);
        $db  = $this->db();
        $hr  = (int) $db->setQuery("SELECT COUNT(*) FROM #__dbrb_messages WHERE sender = 'client' AND user_id = " . (int) $me->id . ' AND created > ' . $db->quote(Factory::getDate('-1 hour')->toSql()))->loadResult();
        if ($hr >= 15) {
            return ['ok' => false, 'error' => 'limit'];
        }
        $up = $this->takeUpload();
        if (isset($up['error'])) {
            return ['ok' => false, 'error' => $up['error']];
        }
        if ($body === '' && !$up) {
            return ['ok' => false, 'error' => 'empty'];
        }
        $row = (object) (['user_id' => (int) $me->id, 'sender' => 'client', 'body' => $body, 'page' => mb_substr($page, 0, 255), 'created' => Factory::getDate()->toSql()] + $up);
        $db->insertObject('#__dbrb_messages', $row, 'id');
        if ($this->params->get('n_message', 1)) {
            $u = $this->deskUrls();
            $this->mail($this->notifyAddress(), 'Message from ' . $me->name, $me->name . ' sent you a message',
                ($body !== '' ? '<p style="margin:0 0 12px;white-space:pre-wrap;background:#E5D8C3;border-left:4px solid #EE4B25;padding:12px 14px">' . nl2br(self::h($body)) . '</p>' : '')
                . (!empty($up['fname']) ? '<p style="margin:0 0 12px">Attached: <b>' . self::h($up['fname']) . '</b> (' . round($up['fsize'] / 1024) . ' KB), open it from the desk.</p>' : '')
                . '<p style="margin:0;font-size:14px">' . self::h($me->email) . ($page ? ' · sent from ' . self::h($page) : '') . '</p>',
                $u['front'] . '#desk', 'Reply on the desk', $me->email);
        }

        return $this->thread((int) $me->id, 'client');
    }

    private function studioReply(int $uid, string $raw): array
    {
        $body = self::cleanBody($raw);
        $u    = $uid ? Factory::getUser($uid) : null;
        $up   = $this->takeUpload();
        if (isset($up['error'])) {
            return ['ok' => false, 'error' => $up['error']];
        }
        if (($body === '' && !$up) || !$u || !$u->id) {
            return ['ok' => false, 'error' => 'empty'];
        }
        $row = (object) (['user_id' => $uid, 'sender' => 'studio', 'body' => $body, 'created' => Factory::getDate()->toSql()] + $up);
        $this->db()->insertObject('#__dbrb_messages', $row, 'id');
        if ($this->params->get('n_reply', 1) && $u->email) {
            $first = explode(' ', trim($u->name))[0] ?: 'there';
            $this->mail($u->email, 'New message from Ray at Design by Ray Brown', 'Hi ' . $first . ', you have a new message',
                ($body !== '' ? '<p style="margin:0 0 12px;white-space:pre-wrap;background:#E5D8C3;border-left:4px solid #EE4B25;padding:12px 14px">' . nl2br(self::h($body)) . '</p>' : '')
                . (!empty($up['fname']) ? '<p style="margin:0 0 12px">Ray attached <b>' . self::h($up['fname']) . '</b>. Open your messages to download it.</p>' : '')
                . '<p style="margin:0;font-size:14px">You can reply by logging in and tapping <b>Message Ray</b> at the bottom of any page, or simply reply to this email.</p>',
                $this->deskUrls()['front'] . '#message', 'Open my messages', $this->notifyAddress());
        }

        return $this->thread($uid, 'studio');
    }

    private function setTier(int $uid, string $to): array
    {
        $g = $this->tierIds();
        if (!$uid || !isset($g[$to])) {
            return ['ok' => false, 'error' => 'tier'];
        }
        $groups = array_map('intval', UserHelper::getUserGroups($uid));
        if (array_intersect($groups, [6, 7, 8])) {
            return ['ok' => false, 'error' => 'admin'];
        }
        UserHelper::addUserToGroup($uid, $g[$to]);
        foreach ($g as $title => $gid) {
            if ($title !== $to && \in_array($gid, $groups, true)) {
                UserHelper::removeUserFromGroup($uid, $gid);
            }
        }

        return ['ok' => true];
    }

    private function siteAdd(string $name, string $url, string $kind, int $uid): array
    {
        $url = trim($url);
        if ($url !== '' && !preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'url'];
        }
        $name = trim($name) ?: (string) parse_url($url, PHP_URL_HOST);
        $row  = (object) ['name' => mb_substr($name, 0, 120), 'url' => mb_substr($url, 0, 255), 'kind' => $kind === 'mine' ? 'mine' : 'client', 'user_id' => $uid];
        $this->db()->insertObject('#__dbrb_sites', $row, 'id');
        $this->checkSites((int) $row->id);

        return ['ok' => true, 'sites' => $this->sites()];
    }

    /* ================= site checks ================= */

    private function sites(): array
    {
        return $this->db()->setQuery('SELECT s.id, s.name, s.url, s.kind, s.user_id, s.code, s.ms, s.ssl_days, s.err, s.checked, s.down_since, s.flags_pulled, (CHAR_LENGTH(s.secret) >= 32) AS has_secret, u.name AS client FROM #__dbrb_sites s LEFT JOIN #__users u ON u.id = s.user_id ORDER BY s.kind DESC, s.name')->loadAssocList() ?: [];
    }

    /* ---------- feature switches ---------- */

    private function siteRow(int $id): ?object
    {
        return $id > 0 ? ($this->db()->setQuery('SELECT id, kind, secret FROM #__dbrb_sites WHERE id = ' . $id)->loadObject() ?: null) : null;
    }

    private function siteSecret(int $id): string
    {
        $db = $this->db();
        $k  = (string) $db->setQuery('SELECT secret FROM #__dbrb_sites WHERE id = ' . $id)->loadResult();
        if (\strlen($k) < 32) {
            $k = bin2hex(random_bytes(24));
            $db->setQuery('UPDATE #__dbrb_sites SET secret = ' . $db->quote($k) . ' WHERE id = ' . $id)->execute();
        }

        return $k;
    }

    /** Stored rows for one site: feature => [enabled, settings], plus the newest change time as a unix number. */
    private function flagRows(int $siteId): array
    {
        $rows = $this->db()->setQuery('SELECT feature, enabled, settings, updated FROM #__dbrb_flags WHERE site_id = ' . $siteId)->loadAssocList() ?: [];
        $out  = [];
        $ver  = 1;
        foreach ($rows as $r) {
            $out[$r['feature']] = ['enabled' => (int) $r['enabled'], 'settings' => (string) $r['settings']];
            $ver = max($ver, (int) strtotime($r['updated'] . ' UTC'));
        }

        return [$out, $ver];
    }

    /** The public, signed list a client site pulls. Anything wrong with the request gets the same answer. */
    private function flagsPublic(int $siteId, int $ts, string $sig): array
    {
        $bad = ['ok' => false, 'error' => 'auth'];
        $row = $this->siteRow($siteId);
        if (!$row || !Flags::requestOk($siteId, $ts, $sig, (string) $row->secret, time())) {
            return $bad;
        }
        [$stored, $ver] = $this->flagRows($siteId);
        $this->db()->setQuery('UPDATE #__dbrb_sites SET flags_pulled = ' . $this->db()->quote(Factory::getDate()->toSql()) . ' WHERE id = ' . $siteId)->execute();

        return Flags::build($siteId, (string) $row->kind, $stored, $ver, time(), (string) $row->secret);
    }

    /** Writes one feature. Settings are kept as they are unless new ones are passed. */
    private function flagWrite(int $siteId, string $feature, bool $on, int $uid, ?array $settings = null): void
    {
        $db  = $this->db();
        $row = (object) ['site_id' => $siteId, 'feature' => $feature, 'enabled' => $on ? 1 : 0, 'updated' => Factory::getDate()->toSql(), 'updated_by' => $uid];
        $has = (int) $db->setQuery('SELECT COUNT(*) FROM #__dbrb_flags WHERE site_id = ' . $siteId . ' AND feature = ' . $db->quote($feature))->loadResult();
        if ($settings !== null) {
            $row->settings = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (!$has) {
            $row->settings = '{}';
        }
        $has ? $db->updateObject('#__dbrb_flags', $row, ['site_id', 'feature']) : $db->insertObject('#__dbrb_flags', $row);
    }

    /** feature => settings (defaults filled in) for the Desk's gear panels. */
    private function settingsMap(int $siteId, string $kind): array
    {
        [$stored] = $this->flagRows($siteId);
        $out = [];
        foreach (Flags::merge($kind, $stored) as $k => $f) {
            if (isset(Flags::SETTINGS[$k])) {
                $out[$k] = Flags::cleanSettings($k, (array) $f['settings']);
            }
        }

        return $out;
    }

    private function flagSet(int $siteId, string $feature, bool $on, int $uid): array
    {
        $row = $this->siteRow($siteId);
        if (!$row || !isset(Flags::FEATURES[$feature])) {
            return ['ok' => false, 'error' => 'input'];
        }
        $this->flagWrite($siteId, $feature, $on, $uid);
        $this->log($uid, 'flag', 'site ' . $siteId . ': ' . $feature . ' ' . ($on ? 'on' : 'off'));

        return ['ok' => true, 'flags' => $this->flagMap($siteId, (string) $row->kind)];
    }

    /** One Save for a whole site: only the switches that differ from what is stored are written, one log line. */
    private function flagSave(int $siteId, array $want, array $settingsIn, int $uid): array
    {
        $row = $this->siteRow($siteId);
        if (!$row) {
            return ['ok' => false, 'error' => 'input'];
        }
        $now = $this->flagMap($siteId, (string) $row->kind);
        $chg = [];
        foreach ($want as $feature => $on) {
            if (!isset(Flags::FEATURES[$feature]) || (bool) $on === ($now[$feature] ?? null)) {
                continue;
            }
            $this->flagWrite($siteId, (string) $feature, (bool) $on, $uid);
            $chg[] = $feature . ($on ? ' on' : ' off');
        }
        $curSet = $this->settingsMap($siteId, (string) $row->kind);
        foreach ($settingsIn as $feature => $vals) {
            if (!isset(Flags::SETTINGS[$feature]) || !\is_array($vals)) {
                continue;
            }
            $clean = Flags::cleanSettings((string) $feature, array_merge($curSet[$feature] ?? [], $vals));
            if ($clean === ($curSet[$feature] ?? null)) {
                continue;
            }
            $this->flagWrite($siteId, (string) $feature, (bool) ($this->flagMap($siteId, (string) $row->kind)[$feature] ?? false), $uid, $clean);
            $chg[] = $feature . ' settings';
        }
        if ($chg) {
            $this->log($uid, 'flag', 'site ' . $siteId . ': ' . implode(', ', $chg));
        }

        return ['ok' => true, 'flags' => $this->flagMap($siteId, (string) $row->kind), 'fset' => $this->settingsMap($siteId, (string) $row->kind), 'changed' => \count($chg)];
    }

    private function flagPreset(int $siteId, string $name, int $uid): array
    {
        $row = $this->siteRow($siteId);
        $map = Flags::preset($name);
        if (!$row || $map === null) {
            return ['ok' => false, 'error' => 'input'];
        }
        foreach ($map as $feature => $on) {
            $this->flagWrite($siteId, $feature, (bool) $on, $uid);
        }
        $this->log($uid, 'flag', 'site ' . $siteId . ': preset ' . $name);

        return ['ok' => true, 'flags' => $this->flagMap($siteId, (string) $row->kind)];
    }

    /** feature => bool for the Desk UI. */
    private function flagMap(int $siteId, string $kind): array
    {
        [$stored] = $this->flagRows($siteId);

        return array_map(static fn ($f) => $f['on'], Flags::merge($kind, $stored));
    }

    public function checkSites(int $only = 0): array
    {
        $db   = $this->db();
        $rows = $db->setQuery('SELECT * FROM #__dbrb_sites' . ($only ? ' WHERE id = ' . $only : ''))->loadObjectList();
        if (!$rows || !\function_exists('curl_multi_init')) {
            return $this->sites();
        }
        $mh = curl_multi_init();
        $hs = [];
        foreach ($rows as $r) {
            $h = curl_init($r->url);
            curl_setopt_array($h, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12, CURLOPT_CERTINFO => true,
                CURLOPT_USERAGENT => 'DBRB Studio Desk status check (+https://designbyraybrown.com)',
            ]);
            curl_multi_add_handle($mh, $h);
            $hs[(int) $r->id] = [$h, $r];
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $st === CURLM_OK);

        $now  = Factory::getDate()->toSql();
        $down = [];
        foreach ($hs as $id => [$h, $r]) {
            $code = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE);
            $ms   = (int) round(curl_getinfo($h, CURLINFO_TOTAL_TIME) * 1000);
            $err  = curl_error($h);
            $ssl  = null;
            $ci   = @curl_getinfo($h, CURLINFO_CERTINFO);
            if (\is_array($ci) && !empty($ci[0]['Expire date'])) {
                $t = strtotime($ci[0]['Expire date']);
                if ($t) {
                    $ssl = (int) floor(($t - time()) / 86400);
                }
            }
            $up       = $code >= 200 && $code < 400;
            $wasDown  = $r->down_since !== null;
            $set      = ['code = ' . $code, 'ms = ' . $ms, 'ssl_days = ' . ($ssl === null ? 'NULL' : $ssl), 'err = ' . $db->quote(mb_substr($err, 0, 255)), 'checked = ' . $db->quote($now)];
            if ($up && $wasDown) {
                $set[] = 'down_since = NULL';
            } elseif (!$up && !$wasDown) {
                $set[] = 'down_since = ' . $db->quote($now);
                $down[] = $r->name . ' (' . $r->url . ') ' . ($code ? 'HTTP ' . $code : ($err ?: 'no response'));
            }
            $db->setQuery('UPDATE #__dbrb_sites SET ' . implode(', ', $set) . ' WHERE id = ' . (int) $id)->execute();
            curl_multi_remove_handle($mh, $h);
            curl_close($h);
        }
        curl_multi_close($mh);
        if ($down && $this->params->get('n_down', 1)) {
            $this->mail($this->notifyAddress(), 'Site down: ' . implode(', ', array_map(fn ($d) => strtok($d, ' ('), $down)), 'A site stopped answering',
                '<p style="margin:0">' . implode('<br>', array_map([self::class, 'h'], $down)) . '</p>', $this->deskUrls()['front'] . '#desk', 'Open the desk');
        }

        return $this->sites();
    }

    /* ================= desk data ================= */

    private function clients(): array
    {
        $db = $this->db();
        $g  = $this->tierIds();
        if (!$g) {
            return [];
        }
        $rows = $db->setQuery(
            'SELECT u.id, u.name, u.email, u.registerDate, u.lastvisitDate, u.block, GROUP_CONCAT(g.title) AS tiers'
            . ' FROM #__users u JOIN #__user_usergroup_map m ON m.user_id = u.id JOIN #__usergroups g ON g.id = m.group_id'
            . ' WHERE g.id IN (' . implode(',', $g) . ') GROUP BY u.id ORDER BY u.registerDate DESC'
        )->loadAssocList() ?: [];
        $unread = $db->setQuery("SELECT user_id, COUNT(*) n FROM #__dbrb_messages WHERE sender = 'client' AND read_at IS NULL GROUP BY user_id")->loadAssocList('user_id', 'n') ?: [];
        $est    = [];
        try {
            $est = $db->setQuery('SELECT user_id, COUNT(*) n FROM #__dbrb_estimates GROUP BY user_id')->loadAssocList('user_id', 'n') ?: [];
        } catch (\Throwable $e) {
        }
        foreach ($rows as &$r) {
            $t          = explode(',', (string) $r['tiers']);
            $r['tier']  = end($t);
            foreach (array_reverse(self::TIERS) as $tier) {
                if (\in_array($tier, $t, true)) {
                    $r['tier'] = $tier;
                    break;
                }
            }
            $r['unread'] = (int) ($unread[$r['id']] ?? 0);
            $r['est']    = (int) ($est[$r['id']] ?? 0);
            unset($r['tiers']);
        }

        return $rows;
    }

    private static function logText(string $key): string
    {
        $map = [
            'USER_LOGGED_IN' => 'logged in', 'USER_LOGGED_OUT' => 'logged out', 'USER_UPDATED' => 'updated their profile',
            'USER_REGISTERED' => 'created an account', 'USER_RESET_COMPLETE' => 'reset their password', 'USER_RESET_REQUEST' => 'asked to reset their password',
            'USER_REMIND_REQUEST' => 'asked for a username reminder', 'USER_LOGIN_FAILED' => 'had a failed login', 'USER_ACTIVATED' => 'activated their account',
        ];
        foreach ($map as $k => $v) {
            if (str_ends_with($key, $k)) {
                return $v;
            }
        }
        $k = preg_replace('/^(PLG_[A-Z]+_[A-Z]+_|COM_[A-Z]+_)/', '', $key);

        return strtolower(str_replace('_', ' ', $k));
    }

    private function feed(array $clients): array
    {
        $db   = $this->db();
        $ids  = array_map(fn ($c) => (int) $c['id'], $clients);
        $name = array_column($clients, 'name', 'id');
        $out  = [];
        if ($ids) {
            $in = implode(',', $ids);
            foreach ($db->setQuery('SELECT user_id, message_language_key k, log_date FROM #__action_logs WHERE user_id IN (' . $in . ') ORDER BY log_date DESC LIMIT 60')->loadAssocList() ?: [] as $l) {
                $out[] = ['t' => $l['log_date'], 'u' => (int) $l['user_id'], 'who' => $name[$l['user_id']] ?? '', 'what' => self::logText($l['k']), 'kind' => 'account'];
            }
            foreach ($clients as $c) {
                $out[] = ['t' => $c['registerDate'], 'u' => (int) $c['id'], 'who' => $c['name'], 'what' => 'joined as ' . $c['tier'], 'kind' => 'signup'];
            }
            try {
                foreach ($db->setQuery('SELECT user_id, id, created, head, total FROM #__dbrb_estimates ORDER BY created DESC LIMIT 40')->loadAssocList() ?: [] as $e) {
                    $out[] = ['t' => $e['created'], 'u' => (int) $e['user_id'], 'who' => $name[$e['user_id']] ?? 'Someone', 'what' => 'requested an estimate' . ($e['head'] !== '' ? ': ' . $e['head'] : '') . ($e['total'] !== '' ? ' (' . $e['total'] . ')' : ''), 'kind' => 'estimate'];
                }
            } catch (\Throwable $e) {
            }
        }
        foreach ($db->setQuery("SELECT m.user_id, m.created, m.sender, m.fname, u.name FROM #__dbrb_messages m LEFT JOIN #__users u ON u.id = m.user_id ORDER BY m.created DESC LIMIT 40")->loadAssocList() ?: [] as $m) {
            $out[] = ['t' => $m['created'], 'u' => (int) $m['user_id'], 'who' => $m['sender'] === 'client' ? $m['name'] : 'You', 'what' => ($m['sender'] === 'client' ? 'sent you a message' : 'replied to ' . $m['name']) . ($m['fname'] ? ' with a file (' . $m['fname'] . ')' : ''), 'kind' => 'message'];
        }
        foreach ($db->setQuery('SELECT l.created, l.user_id, l.kind, l.what, u.name FROM #__dbrb_log l LEFT JOIN #__users u ON u.id = l.user_id ORDER BY l.created DESC LIMIT 40')->loadAssocList() ?: [] as $l) {
            $out[] = ['t' => $l['created'], 'u' => (int) $l['user_id'], 'who' => $l['name'] ?: 'Studio', 'what' => $l['what'], 'kind' => $l['kind'] === 'stage' ? 'project' : $l['kind']];
        }
        foreach ($db->setQuery('SELECT name, code, err, down_since FROM #__dbrb_sites WHERE down_since IS NOT NULL')->loadAssocList() ?: [] as $s) {
            $out[] = ['t' => $s['down_since'], 'u' => 0, 'who' => $s['name'], 'what' => 'went down (' . ($s['code'] ? 'HTTP ' . $s['code'] : ($s['err'] ?: 'no response')) . ')', 'kind' => 'site'];
        }
        usort($out, fn ($a, $b) => strcmp((string) $b['t'], (string) $a['t']));

        return \array_slice($out, 0, 80);
    }

    private function deskData(): array
    {
        $db      = $this->db();
        $clients = $this->clients();
        $convos  = $db->setQuery(
            "SELECT m.user_id, u.name, u.email, MAX(m.created) last, SUM(m.sender = 'client' AND m.read_at IS NULL) unread,"
            . ' SUBSTRING_INDEX(GROUP_CONCAT(m.body ORDER BY m.created DESC SEPARATOR 0x1e), 0x1e, 1) preview'
            . ' FROM #__dbrb_messages m LEFT JOIN #__users u ON u.id = m.user_id GROUP BY m.user_id ORDER BY last DESC'
        )->loadAssocList() ?: [];
        foreach ($convos as &$c) {
            $c['preview'] = mb_substr((string) $c['preview'], 0, 110) ?: '(file)';
            $c['unread']  = (int) $c['unread'];
        }
        $sites  = $this->sites();
        $flags  = [];
        $fset   = [];
        foreach ($sites as &$st) {
            $flags[(int) $st['id']] = $this->flagMap((int) $st['id'], (string) $st['kind']);
            $fset[(int) $st['id']]  = $this->settingsMap((int) $st['id'], (string) $st['kind']);
        }
        unset($st);
        $oldest = $db->setQuery('SELECT MIN(IFNULL(checked, \'2000-01-01\')) FROM #__dbrb_sites')->loadResult();

        return [
            'ok'       => true,
            'convos'   => $convos,
            'clients'  => $clients,
            'feed'     => $this->feed($clients),
            'sites'    => $sites,
            'features' => Flags::FEATURES,
            'flags'    => $flags,
            'schema'   => Flags::SETTINGS,
            'fset'     => $fset,
            'stale'    => !$oldest || strtotime($oldest . ' UTC') < time() - 1800,
            'tiers'    => self::TIERS,
            'projects' => $this->projects(),
            'stages'   => self::STAGES,
            'max_mb'   => self::MAX_MB,
            'settings' => $this->settings(),
            'plugins'  => $this->pluginStatus(),
            'site_email' => (string) $this->getApplication()->get('mailfrom'),
        ];
    }

    /* ================= desk markup ================= */

    private function page(string $body): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Studio Desk · Design by Ray Brown</title>'
            . '<link rel="icon" href="' . self::h(Uri::root()) . 'favicon.ico"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;600;700&family=JetBrains+Mono:wght@600;700&display=swap" rel="stylesheet">'
            . '<style>:root{--bg:#E5D8C3;--card:#F3EADB;--ink:#2E1D0B;--accent:#C4421A;--fill:#EE4B25;--onfill:#2E1D0B;--line:#BFA77E;--display:Anton,Impact,sans-serif;--body:Inter,system-ui,sans-serif;--mono:"JetBrains Mono",ui-monospace,monospace}'
            . 'body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.5 var(--body)}main{max-width:1180px;margin:0 auto;padding:28px 20px 80px}.dbd-top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px}.dbd-top a{color:inherit;font:400 22px/1 var(--display);text-transform:uppercase;text-decoration:none}.dbd-top small a{font:600 13px/1 var(--body);text-transform:none;text-decoration:underline}</style></head><body><main>'
            . '<div class="dbd-top"><a href="' . self::h(Uri::root()) . '">Design by Ray Brown</a><small><a href="index.php">Joomla dashboard</a></small></div>'
            . $body . '</main></body></html>';
    }

    /** The desk itself. Used on the front-end profile page (for Studio Admins) and on the backend desk page. */
    public function deskHtml(bool $backend = false): string
    {
        $me = $this->getApplication()->getIdentity();
        if (!$this->isStudio($me)) {
            return '';
        }
        $this->ensureTables();
        $this->ensureStudio($me);
        $cfg = json_encode(['base' => $this->ajaxBase(), 'token' => Session::getFormToken(), 'back' => $this->deskUrls()['back'], 'backend' => $backend]);

        return '<section class="dbd" id="desk" aria-label="Studio Desk">' . self::deskCss()
            . '<div class="dbd-head"><div><p class="dbd-kick">Studio Admin</p><h2 class="dbd-title">Studio Desk</h2></div>'
            . '<div class="dbd-stats"><span data-s="unread">–<small>Unread</small></span><span data-s="clients">–<small>Clients</small></span><span data-s="down">–<small>Sites down</small></span><span data-s="leads">–<small>Leads</small></span></div></div>'
            . '<nav class="dbd-tabs" role="tablist">'
            . '<button role="tab" data-t="inbox" aria-selected="true">Messages</button><button role="tab" data-t="feed">Activity</button><button role="tab" data-t="projects">Projects</button><button role="tab" data-t="sites">Sites</button><button role="tab" data-t="clients">Clients</button><button role="tab" data-t="settings">Notifications</button>'
            . ($backend ? '' : '<a class="dbd-backlink" href="' . self::h($this->deskUrls()['back']) . '" target="_blank" rel="noopener">Open in backend ↗</a>')
            . '</nav>'
            . '<div class="dbd-pane" data-p="inbox"><div class="dbd-inbox"><ul class="dbd-convos"></ul><div class="dbd-thread"><p class="dbd-muted">Pick a conversation.</p></div></div></div>'
            . '<div class="dbd-pane" data-p="feed" hidden><ul class="dbd-feed"></ul></div>'
            . '<div class="dbd-pane" data-p="projects" hidden><div class="dbd-projects"></div>'
            . '<form class="dbd-add dbd-padd"><select name="user_id" aria-label="Client"></select><input name="title" placeholder="Project name (e.g. Website rebuild)" required aria-label="Project name"><select name="stage" aria-label="Stage"></select><input type="date" name="due" aria-label="Due date"><input name="site_url" placeholder="Site address (optional)" aria-label="Site address"><button class="dbd-btn">Add project</button></form></div>'
            . '<div class="dbd-pane" data-p="sites" hidden><div class="dbd-bar"><button type="button" class="dbd-btn" data-a="check">Check all now</button><span class="dbd-muted dbd-checked"></span></div><div class="dbd-scroll"><table class="dbd-table dbd-sites"><thead><tr><th>Site</th><th>Status</th><th>Speed</th><th>SSL</th><th>Checked</th><th></th></tr></thead><tbody></tbody></table></div>'
            . '<h3 class="dbd-sub">Page-editor plugin updates</h3><p class="dbd-muted dbd-plugmeta"></p><div class="dbd-scroll"><table class="dbd-table dbd-plug"><thead><tr><th>Site</th><th>Plugin</th><th>Note</th></tr></thead><tbody></tbody></table></div>'
            . '<form class="dbd-add"><input name="name" placeholder="Name" aria-label="Site name"><input name="url" placeholder="https://example.com" aria-label="Site address" required><select name="kind" aria-label="Type"><option value="client">Client</option><option value="mine">Mine</option></select><select name="user_id" aria-label="Linked client"><option value="0">No linked client</option></select><button class="dbd-btn">Add site</button></form></div>'
            . '<div class="dbd-pane" data-p="clients" hidden><div class="dbd-scroll"><table class="dbd-table dbd-clients"><thead><tr><th>Client</th><th>Tier</th><th>Joined</th><th>Last visit</th><th>Estimates</th><th></th></tr></thead><tbody></tbody></table></div></div>'
            . '<div class="dbd-pane" data-p="settings" hidden><form class="dbd-set">'
            . '<label class="dbd-field">Send notices to<input type="email" name="notify_email" placeholder=""></label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_message"> Email me when a client sends a message</label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_reply"> Email clients when I reply</label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_signup"> Email me when someone creates an account</label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_login"> Email me when a client logs in</label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_down"> Email me when a site stops answering</label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_plugin"> Email me when a site is behind on the page-editor plugin</label>'
            . '<label class="dbd-sw"><input type="checkbox" name="n_stage"> Email clients when their project moves forward</label>'
            . '<p class="dbd-muted dbd-sumurl"></p>'
            . '<button class="dbd-btn">Save</button> <span class="dbd-muted dbd-saved"></span></form></div>'
            . '<script>window.DBD=' . $cfg . ';</script><script>' . self::deskJs() . '</script></section>';
    }

    private static function deskCss(): string
    {
        return '<style>
.dbd{background:var(--card);border:2px solid var(--ink);border-radius:0 0 0 var(--r,40px);padding:24px 26px;color:var(--ink)}
.dbd-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:16px;margin-bottom:16px}
.dbd-kick{font:700 12px/1 var(--mono);letter-spacing:.14em;text-transform:uppercase;color:var(--accent);margin:0 0 8px}
.dbd-title{font:400 clamp(30px,4vw,44px)/1 var(--display);text-transform:uppercase;margin:0}
.dbd-stats{display:flex;flex-wrap:wrap;gap:10px}
.dbd-stats span{min-width:86px;padding:10px 12px;border:2px solid var(--ink);border-radius:0 0 0 12px;background:var(--bg);font:400 28px/1 var(--display);text-align:center}
.dbd-stats span.is-hot{background:var(--fill);color:var(--onfill)}
.dbd-stats small{display:block;margin-top:6px;font:700 10px/1 var(--mono);letter-spacing:.1em;text-transform:uppercase}
.dbd-tabs{display:flex;flex-wrap:wrap;gap:6px;border-bottom:2px solid var(--ink);margin-bottom:16px;align-items:flex-end}
.dbd-tabs button{border:2px solid var(--ink);border-bottom:0;background:var(--bg);color:var(--ink);padding:10px 14px;font:700 12px/1 var(--body);letter-spacing:.08em;text-transform:uppercase;cursor:pointer;border-radius:0}
.dbd-tabs button[aria-selected=true]{background:var(--ink);color:var(--bg)}
.dbd-backlink{margin-left:auto;font-size:13px;padding-bottom:8px;color:inherit}
.dbd-muted{opacity:.7;font-size:14px}
.dbd-inbox{display:grid;grid-template-columns:minmax(220px,320px) 1fr;gap:16px;min-height:380px}
.dbd-convos{list-style:none;margin:0;padding:0;border:2px solid var(--ink);max-height:520px;overflow:auto;background:var(--bg)}
.dbd-convos li{padding:12px 14px;border-bottom:1px solid var(--line);cursor:pointer}
.dbd-convos li:hover,.dbd-convos li.is-on{background:var(--card)}
.dbd-convos b{display:flex;justify-content:space-between;gap:8px}
.dbd-convos em{font-style:normal;background:var(--fill);color:var(--onfill);border-radius:10px;padding:0 7px;font-size:12px}
.dbd-convos span{display:block;font-size:13px;opacity:.75;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dbd-thread{display:flex;flex-direction:column;border:2px solid var(--ink);background:var(--bg);min-height:380px}
.dbd-thread h3{margin:0;padding:12px 14px;border-bottom:2px solid var(--ink);font:400 22px/1 var(--display);text-transform:uppercase}
.dbd-thread h3 small{font:400 13px/1 var(--body);text-transform:none;margin-left:8px;opacity:.75}
.dbd-msgs{flex:1;overflow:auto;max-height:420px;padding:14px;display:flex;flex-direction:column;gap:10px}
.dbd-m{max-width:80%;padding:9px 12px;border:2px solid var(--ink);border-radius:0 0 0 12px;white-space:pre-wrap;overflow-wrap:anywhere;background:var(--card)}
.dbd-m--studio{align-self:flex-end;background:var(--ink);color:var(--bg)}
.dbd-m time{display:block;font-size:11px;opacity:.7;margin-top:4px}
.dbd-reply{display:flex;gap:8px;padding:10px;border-top:2px solid var(--ink)}
.dbd-reply textarea{flex:1;min-height:56px;padding:10px;border:2px solid var(--ink);background:var(--card);color:inherit;font:inherit;border-radius:0}
.dbd-btn{border:2px solid var(--ink);background:var(--fill);color:var(--onfill);padding:10px 16px;font:700 12px/1 var(--body);letter-spacing:.08em;text-transform:uppercase;border-radius:0 0 0 12px;cursor:pointer}
.dbd-btn--ghost{background:transparent;color:var(--ink);padding:6px 10px}
.dbd-btn[disabled]{opacity:.5}
.dbd-feed{list-style:none;margin:0;padding:0;max-height:560px;overflow:auto}
.dbd-feed li{display:grid;grid-template-columns:130px 92px 1fr;gap:12px;padding:10px 4px;border-bottom:1px solid var(--line);font-size:15px}
.dbd-feed time{opacity:.7;font-size:13px}
.dbd-tag{font:700 10px/1 var(--mono);letter-spacing:.08em;text-transform:uppercase;padding:5px 6px;border:1.5px solid var(--ink);border-radius:0 0 0 6px;align-self:start;text-align:center}
.dbd-tag--message{background:var(--fill);color:var(--onfill)}.dbd-tag--site{background:#B3261E;color:#fff;border-color:#B3261E}.dbd-tag--estimate{background:var(--ink);color:var(--bg)}
.dbd-bar{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.dbd-scroll{overflow-x:auto}
.dbd-table{width:100%;border-collapse:collapse;font-size:15px}
.dbd-table th{text-align:left;font:700 11px/1 var(--mono);letter-spacing:.1em;text-transform:uppercase;padding:8px;border-bottom:2px solid var(--ink)}
.dbd-table td{padding:9px 8px;border-bottom:1px solid var(--line);vertical-align:middle}
.dbd-table a{color:inherit}
.dbd-x{padding:2px 8px;margin-right:4px}
.dbd-fx>td{background:rgba(127,127,127,.07);padding:12px 14px}
.dbd-fxbar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px}
.dbd-fxg{border:0;margin:0 0 8px;padding:0}
.dbd-fxg legend{font:700 11px/1 var(--mono);letter-spacing:.1em;text-transform:uppercase;padding:0 0 6px}
.dbd-fxg label{display:block;padding:5px 0;cursor:pointer}
.dbd-fxrow{display:flex;flex-wrap:wrap;align-items:flex-start;gap:6px}.dbd-fxrow>label{flex:1 1 260px}
.dbd-gear{background:none;border:1px solid var(--line);border-radius:6px;cursor:pointer;font-size:16px;line-height:1;padding:4px 8px;margin-top:3px;color:inherit}
.dbd-gearp{flex:1 1 100%;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;padding:8px 0 4px 22px}
.dbd-gf{display:flex!important;flex-direction:column;gap:3px;cursor:default!important}.dbd-gf span{font:700 12px/1.2 var(--mono)}.dbd-gf input,.dbd-gf select{padding:7px;border:1px solid var(--line);border-radius:6px;font:inherit;background:transparent;color:inherit}
.dbd-fxsave{display:flex;gap:10px;align-items:center;margin-top:10px;padding-top:10px;border-top:1px solid var(--line)}
.dbd-table tr.is-mine td:first-child::after{content:"mine";margin-left:6px;font:700 9px/1 var(--mono);text-transform:uppercase;opacity:.6}
.dbd-pill{display:inline-block;padding:4px 9px;border-radius:12px;font:700 11px/1 var(--mono);text-transform:uppercase;letter-spacing:.06em}
.dbd-sub{font:400 22px/1 var(--display);text-transform:uppercase;margin:24px 0 6px}
.dbd-pill--up{background:#2E7D32;color:#fff}.dbd-pill--down{background:#B3261E;color:#fff}.dbd-pill--warn{background:#E0A100;color:#2E1D0B}.dbd-pill--na{background:var(--line);color:var(--ink)}
.dbd-add{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
.dbd-add input,.dbd-add select,.dbd-clients select,.dbd-set input[type=email]{padding:9px 10px;border:2px solid var(--ink);background:var(--bg);color:inherit;font:inherit;border-radius:0}
.dbd-add input[name=url]{flex:1 1 220px}
.dbd-set{display:grid;gap:12px;max-width:560px}
.dbd-reply label{display:flex;align-items:center;justify-content:center;width:44px;border:2px solid var(--ink);cursor:pointer;font-size:18px}
.dbd-fn{padding:4px 12px;font-size:13px}
.dbd-m a{color:inherit;font-weight:700;display:block;margin-top:6px}
.dbd-projects{display:grid;gap:12px}
.dbd-proj{border:2px solid var(--ink);border-radius:0 0 0 14px;background:var(--bg);padding:14px 16px;display:grid;gap:10px}
.dbd-proj header{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;align-items:baseline}
.dbd-proj header b{font:400 22px/1 var(--display);text-transform:uppercase}
.dbd-steps{display:grid;grid-template-columns:repeat(6,1fr);gap:4px}
.dbd-steps button{padding:8px 4px;border:2px solid var(--line);background:transparent;color:var(--ink);font:700 10px/1.1 var(--mono);text-transform:uppercase;letter-spacing:.04em;cursor:pointer;border-radius:0 0 0 8px}
.dbd-steps button.is-done{background:var(--ink);border-color:var(--ink);color:var(--bg)}
.dbd-steps button.is-now{background:var(--fill);border-color:var(--ink);color:var(--onfill)}
.dbd-proj .dbd-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.dbd-proj input{padding:8px 10px;border:2px solid var(--ink);background:var(--card);color:inherit;font:inherit;border-radius:0}
.dbd-proj input[name=note]{flex:1 1 260px}
.dbd-padd select,.dbd-padd input{padding:9px 10px;border:2px solid var(--ink);background:var(--bg);color:inherit;font:inherit;border-radius:0}
.dbd-padd input[name=title]{flex:1 1 220px}
@media (max-width:760px){.dbd-steps{grid-template-columns:repeat(3,1fr)}}
.dbd-field{display:grid;gap:6px;font-weight:700}
.dbd-sw{display:flex;gap:10px;align-items:center;font-size:15px}
.dbd-sw input{width:20px;height:20px;accent-color:var(--fill)}
@media (max-width:760px){.dbd{padding:18px}.dbd-inbox{grid-template-columns:1fr}.dbd-feed li{grid-template-columns:1fr;gap:4px}}
</style>';
    }

    private static function deskJs(): string
    {
        return <<<'JS'
(function(){
var C=window.DBD,root=document.getElementById('desk'),D={},cur=0;
function $(s,e){return (e||root).querySelector(s)}function $$(s,e){return Array.prototype.slice.call((e||root).querySelectorAll(s))}
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML}
function dt(s){if(!s||s.indexOf('0000')===0)return '—';var d=new Date(s.replace(' ','T')+'Z');return d.toLocaleString([], {month:'short',day:'numeric',hour:'numeric',minute:'2-digit'})}
function day(s){if(!s||s.indexOf('0000')===0)return 'Never';return new Date(s.replace(' ','T')+'Z').toLocaleDateString([], {month:'short',day:'numeric',year:'numeric'})}
function get(t,q){return fetch(C.base+'&task='+t+(q||''),{credentials:'same-origin'}).then(function(r){return r.json()})}
function post(t,o){var f=new FormData();Object.keys(o||{}).forEach(function(k){f.append(k,o[k])});f.append(C.token,'1');return fetch(C.base+'&task='+t,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json()})}
$$('.dbd-tabs [data-t]').forEach(function(b){b.addEventListener('click',function(){$$('.dbd-tabs [data-t]').forEach(function(x){x.setAttribute('aria-selected',x===b)});$$('.dbd-pane').forEach(function(p){p.hidden=p.dataset.p!==b.dataset.t})})});
function stats(){var u=0;D.convos.forEach(function(c){u+=c.unread});var cl=D.clients.filter(function(c){return c.tier==='Client'}).length,ld=D.clients.length-cl,dn=D.sites.filter(function(s){return s.checked&&!(s.code>=200&&s.code<400)}).length;
[['unread',u],['clients',cl],['down',dn],['leads',ld]].forEach(function(a){var e=$('[data-s='+a[0]+']');e.firstChild.nodeValue=a[1];e.classList.toggle('is-hot',(a[0]==='unread'||a[0]==='down')&&a[1]>0)})}
function convos(){var ul=$('.dbd-convos');if(!D.convos.length){ul.innerHTML='<li class="dbd-muted">No messages yet. Clients see a Message Ray button on every page once they log in.</li>';return}
ul.innerHTML=D.convos.map(function(c){return '<li data-u="'+c.user_id+'"'+(+c.user_id===cur?' class="is-on"':'')+'><b>'+esc(c.name||'Deleted user')+(c.unread?'<em>'+c.unread+'</em>':'')+'</b><span>'+esc(c.preview)+'</span><span>'+dt(c.last)+'</span></li>'}).join('');
$$('li[data-u]',ul).forEach(function(li){li.addEventListener('click',function(){open(+li.dataset.u)})})}
function open(u){cur=u;var c=D.convos.filter(function(x){return +x.user_id===u})[0]||D.clients.filter(function(x){return +x.id===u})[0]||{};
var th=$('.dbd-thread');th.innerHTML='<h3>'+esc(c.name||'Client')+'<small>'+esc(c.email||'')+'</small></h3><div class="dbd-msgs"><p class="dbd-muted">Loading…</p></div><p class="dbd-fn" hidden></p><form class="dbd-reply"><label title="Attach a file (up to '+D.max_mb+' MB)"><input type="file" hidden>📎</label><textarea maxlength="2000" placeholder="Reply… (Ctrl/⌘ + Enter to send)"></textarea><button class="dbd-btn">Send</button></form>';
var f=$('.dbd-reply',th),ta=$('textarea',f),fi=$('input[type=file]',f),fn=$('.dbd-fn',th);
fi.addEventListener('change',function(){var x=fi.files[0];if(x&&x.size>D.max_mb*1048576){alert('Over '+D.max_mb+' MB.');fi.value=''}fn.hidden=!fi.files.length;fn.textContent=fi.files.length?'Attaching: '+fi.files[0].name:''});
f.addEventListener('submit',function(e){e.preventDefault();var v=ta.value.trim(),x=fi.files[0];if(!v&&!x)return;var o={u:u,body:v};if(x)o.file=x;f.querySelector('button').disabled=true;post('reply',o).then(function(r){f.querySelector('button').disabled=false;if(r.ok){ta.value='';fi.value='';fn.hidden=true;msgs(r.messages);refresh()}else alert(r.error==='size'?'That file is too big.':r.error==='type'?'That file type is not allowed.':'Reply did not send.')})});
ta.addEventListener('keydown',function(e){if(e.key==='Enter'&&(e.metaKey||e.ctrlKey))f.requestSubmit()});
get('convo','&u='+u).then(function(r){if(r.ok){msgs(r.messages);refresh()}});$$('.dbd-tabs [data-t=inbox]')[0].click()}
function msgs(list){var m=$('.dbd-msgs');if(!m)return;m.innerHTML=list.length?list.map(function(x){return '<div class="dbd-m dbd-m--'+x.sender+'">'+esc(x.body)+(x.fname?'<a href="'+C.base+'&task=file&id='+x.id+'" target="_blank" rel="noopener">📎 '+esc(x.fname)+' ('+Math.max(1,Math.round(x.fsize/1024))+' KB)</a>':'')+'<time>'+(x.sender==='studio'?'You':'Client')+' · '+dt(x.created)+(x.sender==='studio'?(x.read_at?' · Seen':' · Not seen yet'):'')+'</time></div>'}).join(''):'<p class="dbd-muted">No messages with this client yet. Write the first one below.</p>';m.scrollTop=m.scrollHeight}
function feed(){$('.dbd-feed').innerHTML=D.feed.length?D.feed.map(function(f){return '<li><time>'+dt(f.t)+'</time><span class="dbd-tag dbd-tag--'+f.kind+'">'+f.kind+'</span><span><b>'+esc(f.who)+'</b> '+esc(f.what)+'</span></li>'}).join(''):'<li class="dbd-muted">Nothing yet.</li>'}
function pill(s){if(!s.checked)return '<span class="dbd-pill dbd-pill--na">Not checked</span>';var up=s.code>=200&&s.code<400;return '<span class="dbd-pill dbd-pill--'+(up?'up':'down')+'" title="'+esc(s.err)+'">'+(up?'Up':'Down')+' · '+(s.code||'no answer')+'</span>'}
function ssl(d){if(d===null||d===undefined||d==='')return '<span class="dbd-pill dbd-pill--na">?</span>';d=+d;return '<span class="dbd-pill dbd-pill--'+(d<0?'down':d<15?'warn':'up')+'">'+(d<0?'Expired':d+' days')+'</span>'}
var OPEN={},PEND={},PENDS={},GEAR={},SAVED={};
function fcount(s){var F=D.features||{},f=(D.flags||{})[s.id]||{},t=Object.keys(F);return t.filter(function(k){return f[k]}).length+' of '+t.length+' features on'}
function fval(id,k,key,def){var p=(PENDS[id]||{})[k];if(p&&p[key]!==undefined)return p[key];var v=((D.fset||{})[id]||{})[k];return v&&v[key]!==undefined?v[key]:def}
function fgear(s,k){var sc=(D.schema||{})[k];if(!sc)return '';var id=s.id,o=GEAR[id+':'+k],h='<button type="button" class="dbd-gear" data-gear="'+id+':'+k+'" aria-expanded="'+(o?'true':'false')+'" aria-label="Settings for '+esc(D.features[k][0])+'" title="Settings">⚙</button>';
if(!o)return h;h+='<div class="dbd-gearp">';Object.keys(sc).forEach(function(key){var f=sc[key],t=f[1],v=fval(id,k,key,f[2]),a='data-sset="'+id+':'+k+':'+key+'"',inp;
if(t.indexOf('select:')===0){inp='<select '+a+'>'+t.slice(7).split('|').map(function(x){return '<option value="'+esc(x)+'"'+(x===v?' selected':'')+'>'+esc(x||'(none)')+'</option>'}).join('')+'</select>'}
else inp='<input '+a+' type="'+(t==='email'?'email':'text')+'" value="'+esc(v)+'"'+(t==='time'?' placeholder="HH:MM" maxlength="5"':' maxlength="'+(t==='email'?120:80)+'"')+'>';
h+='<label class="dbd-gf"><span>'+esc(f[0])+'</span>'+inp+'<small class="dbd-muted">'+esc(f[3])+'</small></label>'});return h+'</div>'}
function fdetail(s){var F=D.features||{},P=PEND[s.id]||{},dirty=Object.keys(P).length>0||Object.keys(PENDS[s.id]||{}).length>0,f=Object.assign({},(D.flags||{})[s.id]||{},P),g={};Object.keys(F).forEach(function(k){(g[F[k][1]]=g[F[k][1]]||[]).push(k)});
var h='<tr class="dbd-fx"><td colspan="6"><div class="dbd-fxbar"><button type="button" class="dbd-btn dbd-btn--ghost" data-preset="basic" data-site="'+s.id+'">Basic</button> <button type="button" class="dbd-btn dbd-btn--ghost" data-preset="all" data-site="'+s.id+'">All on</button> <button type="button" class="dbd-btn dbd-btn--ghost" data-skey="'+s.id+'">'+(+s.has_secret?'Show site key':'Make site key')+'</button> <small class="dbd-muted">'+(s.flags_pulled?'Site last pulled its list '+esc(dt(s.flags_pulled)):'Site has not pulled its list yet')+'</small></div>';
Object.keys(g).forEach(function(n){h+='<fieldset class="dbd-fxg"><legend>'+esc(n)+'</legend>'+g[n].map(function(k){return '<div class="dbd-fxrow"><label title="'+esc(F[k][3])+'"><input type="checkbox" data-site="'+s.id+'" data-feat="'+k+'"'+(f[k]?' checked':'')+'> '+esc(F[k][0])+'<small class="dbd-muted"> '+esc(F[k][3])+'</small></label>'+fgear(s,k)+'</div>'}).join('')+'</fieldset>'});
return h+'<div class="dbd-fxsave"><button type="button" class="dbd-btn" data-save="'+s.id+'"'+(dirty?'':' disabled')+'>Save</button> <small class="dbd-muted dbd-fxmsg">'+(dirty?'Unsaved changes':(SAVED[s.id]?'Saved. The client site picks it up within about a minute.':''))+'</small></div></td></tr>'}
function sites(){$('.dbd-sites tbody').innerHTML=D.sites.map(function(s){return '<tr class="'+(s.kind==='mine'?'is-mine':'')+'"><td><button type="button" class="dbd-btn dbd-btn--ghost dbd-x" data-open="'+s.id+'" aria-expanded="'+(OPEN[s.id]?'true':'false')+'" aria-label="Features for '+esc(s.name)+'">'+(OPEN[s.id]?'▾':'▸')+'</button> <a href="'+esc(s.url)+'" target="_blank" rel="noopener">'+esc(s.name)+'</a>'+(s.client?'<br><small class="dbd-muted">'+esc(s.client)+'</small>':'')+'<br><small class="dbd-muted">'+fcount(s)+'</small></td><td>'+pill(s)+'</td><td>'+(s.checked&&s.ms?(s.ms/1000).toFixed(1)+'s':'—')+'</td><td>'+ssl(s.ssl_days)+'</td><td><small>'+dt(s.checked)+'</small></td><td><button type="button" class="dbd-btn dbd-btn--ghost" data-del="'+s.id+'" aria-label="Remove '+esc(s.name)+'">×</button></td></tr>'+(OPEN[s.id]?fdetail(s):'')}).join('');
$$('[data-del]',$('.dbd-sites')).forEach(function(b){b.addEventListener('click',function(){if(confirm('Stop tracking this site?'))post('site_del',{id:b.dataset.del}).then(refresh)})});
$$('[data-open]',$('.dbd-sites')).forEach(function(b){b.addEventListener('click',function(){OPEN[b.dataset.open]=!OPEN[b.dataset.open];sites()})});
$$('[data-feat]',$('.dbd-sites')).forEach(function(c){c.addEventListener('change',function(){var id=c.dataset.site,saved=((D.flags||{})[id]||{})[c.dataset.feat]?1:0,P=PEND[id]=PEND[id]||{};if((c.checked?1:0)===saved)delete P[c.dataset.feat];else P[c.dataset.feat]=c.checked?1:0;delete SAVED[id];var box=c.closest('.dbd-fx'),n=Object.keys(P).length+Object.keys(PENDS[id]||{}).length;box.querySelector('[data-save]').disabled=!n;box.querySelector('.dbd-fxmsg').textContent=n?'Unsaved changes':''})});
$$('[data-gear]',$('.dbd-sites')).forEach(function(b){b.addEventListener('click',function(){GEAR[b.dataset.gear]=!GEAR[b.dataset.gear];sites()})});
$$('[data-sset]',$('.dbd-sites')).forEach(function(i){i.addEventListener('input',function(){var p=i.dataset.sset.split(':'),id=p[0],k=p[1],key=p[2],saved=(((D.fset||{})[id]||{})[k]||{})[key];var S=PENDS[id]=PENDS[id]||{};S[k]=S[k]||{};if(i.value===(saved===undefined?'':saved))delete S[k][key];else S[k][key]=i.value;if(!Object.keys(S[k]).length)delete S[k];if(!Object.keys(S).length)delete PENDS[id];delete SAVED[id];var box=i.closest('.dbd-fx'),n=Object.keys(PEND[id]||{}).length+Object.keys(PENDS[id]||{}).length;box.querySelector('[data-save]').disabled=!n;box.querySelector('.dbd-fxmsg').textContent=n?'Unsaved changes':''})});
$$('[data-preset]',$('.dbd-sites')).forEach(function(b){b.addEventListener('click',function(){var id=b.dataset.site,F=D.features||{},P=PEND[id]={};Object.keys(F).forEach(function(k){var want=b.dataset.preset==='all'?1:(+F[k][2]?1:0),saved=((D.flags||{})[id]||{})[k]?1:0;if(want!==saved)P[k]=want});delete SAVED[id];sites()})});
$$('[data-save]',$('.dbd-sites')).forEach(function(b){b.addEventListener('click',function(){var id=b.dataset.save,P=PEND[id]||{},S=PENDS[id]||{};if(!Object.keys(P).length&&!Object.keys(S).length)return;if(P.member_home===0&&!confirm('Turn off Member home? Clients on this site lose their landing page.'))return;b.disabled=true;b.textContent='Saving...';post('flag_save',{site:id,flags:JSON.stringify(P),settings:JSON.stringify(S)}).then(function(r){if(!r.ok){alert('Could not save. Nothing was changed.');b.disabled=false;b.textContent='Save';return}D.flags[id]=r.flags;D.fset=D.fset||{};D.fset[id]=r.fset||D.fset[id];delete PEND[id];delete PENDS[id];SAVED[id]=1;sites()})})});
$$('[data-skey]',$('.dbd-sites')).forEach(function(b){b.addEventListener('click',function(){post('flag_secret',{site:b.dataset.skey}).then(function(r){if(!r.ok){alert('Could not get the key.');return}var w=b.parentNode,i=w.querySelector('.dbd-key');if(!i){i=document.createElement('input');i.className='dbd-key';i.readOnly=true;i.size=52;i.setAttribute('aria-label','Site key');w.appendChild(i);var n=document.createElement('b');n.className='dbd-keyn';w.appendChild(n);var c=document.createElement('button');c.type='button';c.className='dbd-btn';c.textContent='Copy key';w.appendChild(c);c.addEventListener('click',function(){i.focus();i.select();var ok=function(){c.textContent='Copied'};if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(i.value).then(ok,function(){try{document.execCommand('copy')}catch(e){}ok()})}else{try{document.execCommand('copy')}catch(e){}ok()}})}w.querySelector('.dbd-keyn').textContent='Site number: '+r.site;i.value=r.secret;i.focus();i.select();b.textContent='Show site key'})})});
}
function clients(){var opts=D.tiers.map(function(t){return '<option>'+t+'</option>'}).join('');
$('.dbd-clients tbody').innerHTML=D.clients.length?D.clients.map(function(c){return '<tr><td><b>'+esc(c.name)+'</b><br><small>'+esc(c.email)+'</small>'+(+c.block?' <span class="dbd-pill dbd-pill--down">Blocked</span>':'')+'</td><td><select data-tier="'+c.id+'" aria-label="Tier for '+esc(c.name)+'">'+opts.replace('<option>'+c.tier+'<','<option selected>'+c.tier+'<')+'</select></td><td><small>'+day(c.registerDate)+'</small></td><td><small>'+day(c.lastvisitDate)+'</small></td><td>'+c.est+'</td><td><button type="button" class="dbd-btn dbd-btn--ghost" data-msg="'+c.id+'">Message'+(c.unread?' ('+c.unread+')':'')+'</button></td></tr>'}).join(''):'<tr><td colspan="6" class="dbd-muted">No client accounts yet.</td></tr>';
$$('[data-tier]',$('.dbd-clients')).forEach(function(s){s.addEventListener('change',function(){post('tier',{u:s.dataset.tier,to:s.value}).then(function(r){if(!r.ok)alert('Could not change the tier.');refresh()})})});
$$('[data-msg]',$('.dbd-clients')).forEach(function(b){b.addEventListener('click',function(){open(+b.dataset.msg)})});
var sel=$('[data-p=sites] .dbd-add select[name=user_id]');sel.innerHTML='<option value="0">No linked client</option>'+D.clients.map(function(c){return '<option value="'+c.id+'">'+esc(c.name)+'</option>'}).join('')}
function projects(){var box=$('.dbd-projects'),S=D.stages;
box.innerHTML=D.projects.length?D.projects.map(function(p){var st=+p.stage;return '<form class="dbd-proj" data-id="'+p.id+'"><header><b>'+esc(p.title)+'</b><span class="dbd-muted">'+esc(p.name||'No client linked')+(p.due?' · due '+esc(p.due):'')+(p.site_url?' · <a href="'+esc(p.site_url)+'" target="_blank" rel="noopener">site</a>':'')+'</span></header>'
+'<div class="dbd-steps">'+S.map(function(n,i){var k=i+1;return '<button type="button" data-stage="'+k+'" class="'+(k<st?'is-done':k===st?'is-now':'')+'" title="Move to '+n+'">'+k+'. '+esc(n)+'</button>'}).join('')+'</div>'
+'<div class="dbd-row"><input name="note" maxlength="500" value="'+esc(p.note)+'" placeholder="Note the client sees (e.g. Waiting on your photos)"><input type="date" name="due" value="'+esc(p.due||'')+'" aria-label="Due date"><button class="dbd-btn">Save</button><button type="button" class="dbd-btn dbd-btn--ghost" data-pdel>Delete</button></div></form>'}).join(''):'<p class="dbd-muted">No projects yet. Add one below; the client sees its stage and note on their profile page.</p>';
$$('.dbd-proj',box).forEach(function(f){var id=f.dataset.id,p=D.projects.filter(function(x){return x.id==id})[0];
function save(stage){post('proj_save',{id:id,title:p.title,user_id:p.user_id,site_url:p.site_url,stage:stage||p.stage,note:f.elements.note.value,due:f.elements.due.value}).then(function(r){if(r.ok){D.projects=r.projects;projects();refresh()}else alert('Did not save.')})}
f.addEventListener('submit',function(e){e.preventDefault();save()});
$$('[data-stage]',f).forEach(function(b){b.addEventListener('click',function(){if(+b.dataset.stage!==+p.stage)save(+b.dataset.stage)})});
$('[data-pdel]',f).addEventListener('click',function(){if(confirm('Delete this project?'))post('proj_del',{id:id}).then(function(r){D.projects=r.projects;projects()})})});
var a=$('.dbd-padd');a.elements.user_id.innerHTML='<option value="0">Client…</option>'+D.clients.map(function(c){return '<option value="'+c.id+'">'+esc(c.name)+'</option>'}).join('');a.elements.stage.innerHTML=S.map(function(n,i){return '<option value="'+(i+1)+'">'+(i+1)+'. '+n+'</option>'}).join('')}
$('.dbd-padd').addEventListener('submit',function(e){e.preventDefault();var el=e.target.elements;post('proj_save',{user_id:el.user_id.value,title:el.title.value,stage:el.stage.value,due:el.due.value,site_url:el.site_url.value}).then(function(r){if(r.ok){e.target.reset();D.projects=r.projects;projects()}else alert('Give the project a name.')})});
function settings(){var f=$('.dbd-set'),s=D.settings;f.notify_email.value=s.notify_email;f.notify_email.placeholder=D.site_email+' (site email)';['n_message','n_reply','n_signup','n_login','n_down','n_plugin','n_stage'].forEach(function(k){f[k].checked=!!+s[k]})}
$('.dbd-set').addEventListener('submit',function(e){e.preventDefault();var f=e.target,o={notify_email:f.notify_email.value};['n_message','n_reply','n_signup','n_login','n_down','n_plugin','n_stage'].forEach(function(k){if(f[k].checked)o[k]=1});post('settings',o).then(function(r){$('.dbd-saved').textContent=r.ok?'Saved.':'Did not save.'})});
$('[data-p=sites] .dbd-add').addEventListener('submit',function(e){e.preventDefault();var f=e.target;var el=f.elements;post('site_add',{name:el['name'].value,url:el['url'].value,kind:el['kind'].value,user_id:el['user_id'].value}).then(function(r){if(r.ok){f.reset();refresh()}else alert('Check the address and try again.')})});
function plug(){var p=D.plugins,m=$('.dbd-plugmeta'),b=$('.dbd-plug tbody');if(!p){m.textContent='No update run reported yet.';b.innerHTML='';return}var lab={current:['up','Current'],updated:['up','Updated'],behind:['warn','Behind'],fail:['down','Failed'],skip:['warn','Skipped']};m.textContent='Last run '+dt(p.ts)+(p.apply?'':' (dry run, nothing changed)')+(p.sha?' · plugin '+p.sha.slice(0,8):'');b.innerHTML=p.sites.map(function(s){var l=lab[s.state]||['down',s.state];return '<tr><td>'+esc(s.site)+'</td><td><span class="dbd-pill dbd-pill--'+l[0]+'">'+l[1]+'</span></td><td><small class="dbd-muted">'+esc(s.note)+'</small></td></tr>'}).join('')}
function check(){var b=$('[data-a=check]');b.disabled=true;b.textContent='Checking…';return get('check').then(function(r){b.disabled=false;b.textContent='Check all now';if(r.ok){D.sites=r.sites;sites();stats()}})}
$('[data-a=check]').addEventListener('click',check);
var first=true;function refresh(){return get('data').then(function(r){if(!r.ok)return;D=r;stats();convos();feed();sites();plug();clients();if(!$('.dbd-projects').contains(document.activeElement)&&!$('.dbd-padd').contains(document.activeElement))projects();if(first){settings();first=false;if(r.stale)check();get('summary_url').then(function(x){if(x.ok)$('.dbd-sumurl').innerHTML='Daily summary feed (private link for your morning update script):<br><code style="word-break:break-all">'+esc(x.url)+'</code>'})}})}
refresh();setInterval(function(){if(!document.hidden)refresh()},30000);
})();
JS;
    }
}
