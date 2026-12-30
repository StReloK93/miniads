<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Bazani siqilgan SQL faylga (.sql.gz) yozadi. mysqldump kerak emas: serverda u qayerdaligi va
 * parolni buyruq qatorida berish muammo — hammasi ilovaning o'z ulanishi orqali.
 * MySQL/MariaDB; SQLite — testlar va dasturchi kompyuteri uchun.
 */
class SqlDump
{
    /** Fayl oxirida turadi: bo'lmasa nusxa chala */
    private const END_MARK = '-- Nusxa tugadi';

    private const ROWS_PER_INSERT = 500;
    private const BYTES_PER_INSERT = 1_000_000;

    private Connection $db;
    private bool $mysql;

    /** @var resource */
    private $file;

    /** @param  string[]  $withoutRows  vaqtinchalik jadvallar: faqat tuzilishi yoziladi */
    public function __construct(private array $withoutRows = [])
    {
    }

    /** @return array{tables: int, rows: int} */
    public function write(string $path): array
    {
        $this->db = $this->connect();
        $this->file = gzopen($path, 'wb6') ?: throw new RuntimeException("Faylga yozib bo'lmadi: {$path}");
        $tables = 0;
        $rows = 0;

        try {
            $this->begin();
            foreach ($this->tables() as $table => $create) {
                $this->put("\nDROP TABLE IF EXISTS {$this->name($table)};\n{$create};\n");
                if (! in_array($table, $this->withoutRows, true)) {
                    $rows += $this->rows($table);
                }
                $tables++;
            }
            $this->put($this->mysql ? "\nSET FOREIGN_KEY_CHECKS = 1;\n" : "\nCOMMIT;\nPRAGMA foreign_keys = ON;\n");
            $this->put(self::END_MARK . "\n");
        } finally {
            $closed = gzclose($this->file);
            if ($this->mysql) {
                $this->db->disconnect();
            }
        }
        if (! $closed) {
            throw new RuntimeException("Fayl oxirigacha yozilmadi (disk to'lgan bo'lishi mumkin).");
        }

        return ['tables' => $tables, 'rows' => $rows];
    }

    /** Fayl buzilmagan va oxirigacha yozilganmi: qaytadan to'liq o'qib chiqiladi */
    public static function isComplete(string $path): bool
    {
        $file = gzopen($path, 'rb');
        if (! $file) {
            return false;
        }
        $tail = '';
        while (! gzeof($file)) {
            $chunk = gzread($file, 1 << 20);
            if ($chunk === false) {
                break;
            }
            $tail = substr($tail . $chunk, -100);
        }
        gzclose($file);

        return str_ends_with(rtrim($tail), self::END_MARK);
    }

    /** Alohida ulanish: so'rovlar xotiraga to'liq olinmaydi va qiymatlar bazadagi aniq yozuvida keladi */
    private function connect(): Connection
    {
        $default = DB::connection();
        $this->mysql = in_array($default->getDriverName(), ['mysql', 'mariadb'], true);
        if (! $this->mysql) {
            return $default;
        }

        $config = $default->getConfig();

        return DB::build([
            ...$config,
            'name' => 'backup',
            // "+": kalitlar raqamli (PDO::ATTR_...), "..." ularni qayta raqamlab yuborardi
            'options' => [
                PDO::ATTR_STRINGIFY_FETCHES => true,
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
            ] + ($config['options'] ?? []),
        ]);
    }

    private function begin(): void
    {
        $this->put('-- ' . config('app.name') . ', ' . now()->format('d.m.Y H:i') . "\n");
        if (! $this->mysql) {
            $this->put("PRAGMA foreign_keys = OFF;\nBEGIN;\n");

            return;
        }

        // TIMESTAMP qiymatlari UTC'da yoziladi va UTC'da tiklanadi: serverning vaqt zonasi farq qilsa ham siljimaydi
        $this->db->unprepared("SET time_zone = '+00:00'");
        // Nusxa davomida ilova ishlayveradi, fayldagi hamma jadval esa bitta lahzadagi holatda bo'ladi
        $this->db->unprepared('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->unprepared('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        $this->put(
            "-- Tiklash: arxivdan chiqarib, bo'sh bazaga: mysql -u FOYDALANUVCHI -p BAZA < fayl.sql\n"
            . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n",
        );
    }

    /** @return array<string, string> [jadval => CREATE TABLE ...] */
    private function tables(): array
    {
        if (! $this->mysql) {
            return collect($this->db->select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"))
                ->pluck('sql', 'name')->all();
        }

        $tables = [];
        foreach ($this->db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $name = (string) array_values((array) $row)[0];
            $tables[$name] = (string) ((array) $this->db->selectOne("SHOW CREATE TABLE {$this->name($name)}"))['Create Table'];
        }

        return $tables;
    }

    /** Jadval qatorlari: katta jadval ham xotirani to'ldirmaydi (bittalab o'qiladi, bo'lib yoziladi) */
    private function rows(string $table): int
    {
        [$columns, $binary] = $this->columns($table);
        $names = implode(', ', array_map($this->name(...), $columns));
        $insert = "INSERT INTO {$this->name($table)} ({$names}) VALUES\n";
        $pdo = $this->db->getPdo();
        $total = 0;
        $values = [];
        $bytes = 0;

        $statement = $pdo->query("SELECT {$names} FROM {$this->name($table)}");
        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            foreach ($row as $index => $value) {
                $row[$index] = match (true) {
                    $value === null => 'NULL',
                    $binary[$index] && $value !== '' => ($this->mysql ? '0x' . bin2hex($value) : "X'" . bin2hex($value) . "'"),
                    default => $pdo->quote((string) $value),
                };
            }
            $values[] = $line = '(' . implode(', ', $row) . ')';
            $bytes += strlen($line);
            $total++;
            if (count($values) >= self::ROWS_PER_INSERT || $bytes >= self::BYTES_PER_INSERT) {
                $this->put($insert . implode(",\n", $values) . ";\n");
                [$values, $bytes] = [[], 0];
            }
        }
        $statement->closeCursor();
        if ($values) {
            $this->put($insert . implode(",\n", $values) . ";\n");
        }

        return $total;
    }

    /** @return array{0: string[], 1: bool[]} [ustunlar, ikkilik (blob) ustunmi]; hisoblanadigan ustunlar yozilmaydi */
    private function columns(string $table): array
    {
        $columns = [];
        $binary = [];
        $query = $this->mysql ? "SHOW COLUMNS FROM {$this->name($table)}" : "PRAGMA table_info({$this->name($table)})";
        foreach ($this->db->select($query) as $column) {
            $column = array_change_key_case((array) $column);
            if (preg_match('/(virtual|stored|persistent) generated/i', (string) ($column['extra'] ?? ''))) {
                continue;
            }
            $columns[] = (string) ($column['field'] ?? $column['name']);
            $binary[] = (bool) preg_match('/blob|binary/i', (string) $column['type']);
        }

        return [$columns, $binary];
    }

    private function name(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    private function put(string $sql): void
    {
        if (gzwrite($this->file, $sql) !== strlen($sql)) {
            throw new RuntimeException("Faylga yozib bo'lmadi (disk to'lgan bo'lishi mumkin).");
        }
    }
}
