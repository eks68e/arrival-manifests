<?php

namespace Tests\Feature;

use App\Models\Decision;
use App\Models\ManifestImport;
use App\Models\Upload;
use App\Support\PrivateFiles;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

/** What protects the pilgrims' data around the pages: the browser, the login, the disk and the history. */
#[Group('access')]
class ProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
    }

    public function test_every_page_tells_the_browser_to_run_only_our_scripts(): void
    {
        $this->import('IHS');
        $record = $this->record('IHS', 'Line 38');

        foreach (['login' => route('login'), 'person' => route('records.show', $record), 'reports' => route('reports.arrivals')] as $page => $url) {
            $page === 'login' || $this->actingAs($this->user('ihs-entry'));
            $answer = $this->get($url)->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertSame(1, preg_match("/script-src 'nonce-(\w{32})'/", (string) $answer->headers->get('Content-Security-Policy'), $m), $page);

            // A script without the number of this answer, or one inside an attribute, would silently not run.
            $html = (string) $answer->getContent();
            $this->assertSame(substr_count($html, '<script'), substr_count($html, "<script nonce=\"{$m[1]}\""), $page);
            $this->assertDoesNotMatchRegularExpression('/<[^>]+\son[a-z]+="/', $html, $page);
        }

        $this->get('/no-such-page')->assertNotFound()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_one_address_cannot_try_a_password_on_every_name(): void
    {
        Log::spy();
        for ($i = 0; $i < 30; $i++) {
            $this->post('/login', ['username' => "de-name{$i}-1", 'password' => 'summer-2027'])->assertSessionHasErrors(['username' => 'The username or password is not right.']);
        }
        $this->freezeTime();
        $this->post('/login', ['username' => 'de-other-1', 'password' => 'summer-2027'])->assertSessionHasErrors(['username' => 'Too many attempts. Try again in '.RateLimiter::availableIn('login-from:127.0.0.1').' seconds.']);

        // The log says that it happened, but never what was typed.
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $message === 'Login failed.' && ! str_contains(json_encode($context), 'summer') && ! str_contains(json_encode($context), 'name'))->times(30);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => $message === 'Login locked.')->once();
    }

    public function test_a_new_password_ends_the_sessions_on_other_devices(): void
    {
        $user = $this->user('ihs-entry');
        $this->actingAs($user)->get('/')->assertOk();
        $user->forceFill(['password' => 'another-pass-2027'])->save(); // somewhere else

        $this->get('/')->assertRedirect(route('welcome'));
        $this->assertGuest();
    }

    public function test_the_files_of_the_offices_are_unreadable_on_the_disk(): void
    {
        $list = $this->import('IHS');
        $stored = Storage::get($list->stored_path);
        $this->assertStringNotContainsString('HK5835850', $stored);
        $this->assertStringNotContainsString('IHS-G1', $stored);
        $this->assertSame($this->contents('IHS'), PrivateFiles::get($list->stored_path));
        $this->artisan('manifests:check')->assertSuccessful();

        // A file from before the encryption still works.
        Storage::put($list->stored_path, $this->contents('IHS'));
        $this->artisan('manifests:check')->assertSuccessful();
    }

    public function test_an_import_that_fails_leaves_no_file_behind(): void
    {
        DB::listen(fn ($query) => str_starts_with($query->sql, 'insert into "decisions"') && throw new RuntimeException('The disk is full.'));

        try {
            $this->import('IHS');
            $this->fail('The import should have stopped.');
        } catch (RuntimeException) {
            $this->assertSame([0, []], [ManifestImport::count(), Storage::allFiles('manifests')]);
        }
    }

    public function test_the_database_itself_refuses_to_change_the_history(): void
    {
        $this->import('IHS');
        $before = [Decision::count(), DB::table('status_changes')->count()];

        foreach (['decisions' => ['reason' => 'Another reason'], 'status_changes' => ['to_status' => 'accepted']] as $table => $values) {
            foreach ([fn () => DB::table($table)->update($values), fn () => DB::table($table)->delete()] as $change) {
                try {
                    DB::transaction($change);
                    $this->fail("{$table} could be changed");
                } catch (QueryException $e) {
                    $this->assertStringContainsString('The history cannot be changed', $e->getMessage());
                }
            }
        }
        $this->assertSame($before, [Decision::count(), DB::table('status_changes')->count()]);
    }

    public function test_two_at_the_same_moment_cannot_break_what_the_code_checks(): void
    {
        $list = $this->import('IHS');
        $copy = array_diff_key((array) DB::table('manifest_imports')->find($list->id), ['id' => 1]);
        $person = array_diff_key((array) DB::table('import_records')->where('manifest_import_id', $list->id)->first(), ['id' => 1]);
        $upload = ['office_id' => $list->office_id, 'user_id' => $this->user('ihs-entry')->id, 'filename' => 'large.csv', 'stored_path' => 'uploads/large', 'locale' => 'en'];
        Upload::create($upload);

        $this->assertThrows(fn () => DB::table('manifest_imports')->insert($copy), UniqueConstraintViolationException::class); // a second current list
        $this->assertThrows(fn () => DB::table('import_records')->insert($person), UniqueConstraintViolationException::class); // two people at one place
        $this->assertThrows(fn () => Upload::create($upload), UniqueConstraintViolationException::class); // two large files on their way
        $this->assertTrue(DB::table('manifest_imports')->insert(['is_current' => 0] + $copy)); // older lists are not limited
    }

    public function test_an_office_learns_nothing_about_other_codes(): void
    {
        $this->actingAs($this->user('ihs-entry'));
        foreach (['NHO', 'XXX'] as $code) {
            $this->get(route('audit.index', ['office' => $code]))->assertNotFound();
        }
        $this->get(route('audit.index', ['office' => 'IHS']))->assertOk();
    }
}
