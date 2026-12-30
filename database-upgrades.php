<?php
declare(strict_types=1);

// Database changes that come with the site's own files: the first request after new files arrive applies them, so nobody
// runs SQL by hand. To add one, write its .sql file, give it the next number here, and put the same change and number in
// schema.sql. A file must be safe to run again after stopping halfway: INSERT IGNORE, and no semicolons inside a statement.
const DATABASE_UPGRADES = [
    1 => 'upgrade-wallet.sql',
    2 => 'upgrade-crm.sql',
    3 => 'upgrade-mini-list.sql',
    4 => 'upgrade-announcements.sql',
    5 => 'upgrade-locked-courses.sql',
    6 => 'upgrade-terms.sql',
    7 => 'upgrade-questions.sql',
    8 => 'upgrade-tickets.sql',
    9 => 'upgrade-ticket-images.sql',
    10 => 'upgrade-messages.sql',
    11 => 'upgrade-video-lengths.sql',
    12 => 'upgrade-growth.sql',
];

/** The last upgrade this database has. */
function databaseVersion(PDO $db): int
{
    try {
        return (int) $db->query('SELECT MAX(version) FROM schema_version')->fetchColumn();
    } catch (PDOException $exception) {
        if (($exception->errorInfo[1] ?? 0) === 1146) return 0; // no such table: nothing applied yet
        throw $exception;
    }
}

/** Applies the upgrades this database is missing. One request does it; others that arrive meanwhile wait for it. */
function upgradeDatabase(PDO $db): void
{
    if (databaseVersion($db) >= array_key_last(DATABASE_UPGRADES)) return;
    $lock = $db->quote('videro-upgrade-' . md5((string) $db->query('SELECT DATABASE()')->fetchColumn()));
    if (!$db->query("SELECT GET_LOCK($lock, 25)")->fetchColumn()) {
        throw new RuntimeException('Another request is still upgrading the database');
    }
    try {
        $done = databaseVersion($db);
        $db->exec('SET SESSION lock_wait_timeout=20'); // don't hold the site up behind a long query
        $db->exec('CREATE TABLE IF NOT EXISTS schema_version (version INT UNSIGNED PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        foreach (DATABASE_UPGRADES as $version => $file) {
            if ($version <= $done) continue;
            $sql = file_get_contents(__DIR__ . '/' . $file);
            if ($sql === false) throw new RuntimeException("$file is missing");
            foreach (preg_split('/;\s*(?:\r?\n|\z)/', preg_replace('/^\s*--.*$/m', '', $sql)) as $statement) {
                if (trim($statement) === '') continue;
                try {
                    $db->exec($statement);
                } catch (PDOException $exception) {
                    // The table (1050), column (1060) or index (1061) is there: run by hand before, or by a try that stopped halfway.
                    if (!in_array($exception->errorInfo[1] ?? 0, [1050, 1060, 1061], true)) throw $exception;
                }
            }
            $db->exec("INSERT IGNORE INTO schema_version (version) VALUES ($version)");
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK($lock)")->fetchColumn();
    }
}

/** Why the last upgrade could not be applied (for the setup page), or null. Viewers keep watching meanwhile. */
function databaseUpgradeError(?string $set = null): ?string
{
    static $error = null;
    return $error = $set ?? $error;
}
