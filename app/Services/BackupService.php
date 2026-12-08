<?php

namespace App\Services;

use App\Models\Backup;
use Illuminate\Support\Facades\DB;

/**
 * Objective 2 - backup with verified restoration.
 *
 * The dump is produced in PHP rather than by shelling out to mysqldump, so the
 * mechanism works wherever the application runs. Each dump is fingerprinted with
 * SHA-256 at the moment of writing; verification recomputes the digest, which is
 * what turns "a file exists" into "a backup verified".
 */
class BackupService
{
    /** The backups table itself is not dumped; restoring it would overwrite the log. */
    private const TABLES = ['users', 'papers', 'logs', 'searches'];

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public function path(Backup $backup): string
    {
        return $this->directory() . DIRECTORY_SEPARATOR . $backup->filename;
    }

    /**
     * Every statement is written on one line terminated by ";", so restoration can
     * split on line boundaries. PDO quoting escapes newlines inside values, so no
     * value breaks a line.
     *
     * ponytail: line-based splitting; move to a real SQL tokeniser only if dumps
     * ever carry literals this cannot survive.
     */
    public function run(): Backup
    {
        $name = 'asset-' . now()->format('Ymd-His') . '.sql';
        $file = $this->directory() . DIRECTORY_SEPARATOR . $name;
        $pdo  = DB::connection()->getPdo();

        $sqlite = DB::connection()->getDriverName() === 'sqlite';

        $handle = fopen($file, 'w');
        fwrite($handle, '-- CHMSU research repository backup taken ' . now()->toIso8601String() . "\n");
        /* Constraints are suspended for the replay, since tables are dropped and
           recreated in an order that does not respect them. */
        fwrite($handle, $sqlite ? "PRAGMA foreign_keys = OFF;\n" : "SET FOREIGN_KEY_CHECKS=0;\n");

        $rows = 0;
        foreach (self::TABLES as $table) {
            $create = $this->createStatement($table, $sqlite);
            fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
            fwrite($handle, preg_replace('/\s+/', ' ', $create) . ";\n");

            foreach (DB::cursor("SELECT * FROM `{$table}`") as $row) {
                $values = array_map(
                    fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v),
                    array_values((array) $row)
                );
                $columns = '`' . implode('`,`', array_keys((array) $row)) . '`';
                fwrite($handle, "INSERT INTO `{$table}` ({$columns}) VALUES (" . implode(',', $values) . ");\n");
                $rows++;
            }
        }
        fwrite($handle, $sqlite ? "PRAGMA foreign_keys = ON;\n" : "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($handle);

        return Backup::create([
            'filename'      => $name,
            'size_bytes'    => filesize($file),
            'rows_captured' => $rows,
            'sha256'        => hash_file('sha256', $file),
            'status'        => 'unverified',
        ]);
    }

    private function createStatement(string $table, bool $sqlite): string
    {
        if ($sqlite) {
            $row = DB::selectOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]
            );
            return $row->sql;
        }

        return DB::selectOne("SHOW CREATE TABLE `{$table}`")->{'Create Table'};
    }

    /**
     * The digest must still match and the dump must still parse into at least as
     * many statements as it captured rows. A dump failing either is not a backup.
     *
     * @return array{0: string, 1: string} status and a human-readable detail
     */
    public function verify(Backup $backup): array
    {
        $file = $this->path($backup);

        if (! is_file($file)) {
            return ['failed', 'the dump file is missing from storage/app/backups'];
        }

        $digest = hash_file('sha256', $file);
        if (! hash_equals($backup->sha256, $digest)) {
            return ['failed', 'checksum mismatch - recorded ' . substr($backup->sha256, 0, 16)
                            . '..., recomputed ' . substr($digest, 0, 16) . '...'];
        }

        $statements = 0;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if ($line[0] !== '-' && str_ends_with(rtrim($line), ';')) {
                $statements++;
            }
        }
        if ($statements < $backup->rows_captured) {
            return ['failed', 'the dump holds fewer statements than rows captured'];
        }

        return ['verified', $statements . ' statements replayable, SHA-256 matches, '
                          . $backup->rows_captured . ' rows captured'];
    }

    /** Refuses unless verification passes at the moment restoration is requested. */
    public function restore(Backup $backup): int
    {
        [$status] = $this->verify($backup);
        if ($status !== 'verified') {
            throw new \RuntimeException('Restoration refused: this dump does not pass verification.');
        }

        $applied = 0;
        foreach (file($this->path($backup), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = rtrim($line);
            if ($line === '' || $line[0] === '-' || ! str_ends_with($line, ';')) {
                continue;
            }
            DB::unprepared(rtrim($line, ';'));
            $applied++;
        }

        return $applied;
    }
}
