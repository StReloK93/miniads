<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseBackup;
use App\Services\SchedulerHealth;
use App\Support\SqlDump;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->directory = storage_path('framework/testing/backups-' . Str::random(8));
    config(['backup.path' => $this->directory, 'backup.keep_days' => 14]);
    Cache::flush();
    $this->admin = User::create(['name' => 'Admin', 'role' => 'admin']);
});

afterEach(function () {
    gc_collect_cycles();
    File::deleteDirectory($this->directory);
    @rmdir($this->directory);
});

function systemCheck($test, string $key): array
{
    return collect($test->actingAs($test->admin)->getJson('/api/admin/system')->assertOk()->json('checks'))->firstWhere('key', $key);
}

test('the backup can be restored and holds the same data', function () {
    $value = "O'zbek \"matn\" \\ teskari\nyangi qator 😀 Кирилл ;";
    Setting::setValue('nasty', $value);
    Setting::setValue('empty', '');
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 1, 'created_at' => 1]);

    $this->artisan('backup:database')->assertSuccessful();
    $file = DatabaseBackup::files()->sole();
    $sql = gzdecode(file_get_contents("{$this->directory}/{$file['name']}"));

    $restored = new PDO('sqlite::memory:');
    $restored->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $restored->exec($sql);
    expect($restored->query("SELECT value FROM settings WHERE key = 'nasty'")->fetchColumn())->toBe($value)
        ->and($restored->query("SELECT value FROM settings WHERE key = 'empty'")->fetchColumn())->toBe('')
        ->and($restored->query('SELECT name FROM users')->fetchColumn())->toBe('Admin')
        // Navbat vaqtinchalik: jadvali bor, qatorlari yo'q
        ->and((int) $restored->query('SELECT COUNT(*) FROM jobs')->fetchColumn())->toBe(0);
});

test('one failing check does not take down the status page or the home page', function () {
    Schema::drop('jobs');

    expect(systemCheck($this, 'queue'))->toMatchArray(['status' => 'warning', 'value' => "Tekshirib bo'lmadi"])
        ->and(systemCheck($this, 'disk')['value'])->toContain('GB');
    $this->actingAs($this->admin)->getJson('/api/admin/day')->assertOk()->assertJsonStructure(['metrics', 'attention' => ['system']]);
});

test('a cut-off file is not taken for a finished backup', function () {
    File::ensureDirectoryExists($this->directory);
    (new SqlDump())->write("{$this->directory}/toliq.gz");
    $sql = gzdecode(file_get_contents("{$this->directory}/toliq.gz"));
    file_put_contents("{$this->directory}/chala.gz", gzencode(substr($sql, 0, -200)));

    expect(SqlDump::isComplete("{$this->directory}/toliq.gz"))->toBeTrue()
        ->and(SqlDump::isComplete("{$this->directory}/chala.gz"))->toBeFalse();
});

test('old backups are removed but the last three always stay', function () {
    File::ensureDirectoryExists($this->directory);
    foreach (range(20, 25) as $days) {
        $path = "{$this->directory}/miniads-" . now()->subDays($days)->format('Y-m-d-His') . '.sql.gz';
        file_put_contents($path, 'x');
        touch($path, now()->subDays($days)->timestamp);
    }
    $this->artisan('backup:database')->assertSuccessful();

    // Yangisi + eng oxirgi ikkita eskisi
    expect(DatabaseBackup::files())->toHaveCount(3);
});

test('a failed backup is reported and shown, a later success clears it', function () {
    file_put_contents($this->directory, 'papka emas');
    $this->artisan('backup:database')->assertFailed();
    expect(systemCheck($this, 'backup'))->status->toBe('danger')->note->toContain("papkasini yaratib bo'lmadi");

    File::delete($this->directory);
    $this->artisan('backup:database')->assertSuccessful();
    expect(systemCheck($this, 'backup'))->status->toBe('ok')->note->toBeNull();

    $this->travel(2)->days();
    expect(systemCheck($this, 'backup')['status'])->toBe('warning');
    $this->travel(3)->days();
    expect(systemCheck($this, 'backup')['status'])->toBe('danger');
});

test('a stopped scheduler is shown on the status page and on the home page', function () {
    SchedulerHealth::beat();
    expect(systemCheck($this, 'scheduler')['status'])->toBe('ok');

    $this->travel(30)->minutes();
    expect(systemCheck($this, 'scheduler')['status'])->toBe('danger');
    $this->getJson('/api/admin/day')->assertOk()->assertJsonPath('attention.system', ['Avtomatik ishlar']);
});

test('stuck queue and failed jobs are visible without secrets', function () {
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => 1]);
    DB::table('failed_jobs')->insert([
        'uuid' => Str::uuid(), 'connection' => 'database', 'queue' => 'default',
        'payload' => json_encode(['displayName' => App\Jobs\SyncProductToTelegram::class]),
        'exception' => "RuntimeException: Xato https://api.telegram.org/bot123:ABC/sendPhoto in C:\\app\\X.php:12\n#0 ...",
        'failed_at' => now(),
    ]);

    expect(systemCheck($this, 'queue'))->status->toBe('warning')->value->toBe('1 ta ish kutmoqda');
    $this->getJson('/api/admin/system')
        ->assertJsonPath('failed_jobs.0.label', "E'lonni kanalga chiqarish")
        ->assertJsonPath('failed_jobs.0.error', 'Xato https://api.telegram.org/bot***/sendPhoto');
});

test('only admins see the status', function () {
    $this->actingAs(User::create(['name' => 'Ali']))->getJson('/api/admin/system')->assertForbidden();
    $this->postJson('/api/admin/system/backup')->assertForbidden();
});
