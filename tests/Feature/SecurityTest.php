<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Travas dos achados da auditoria de 2026-12: instalador, factory reset,
 * /dev/reset e backup completo.
 *
 * Tudo roda num storage temporário: nada toca o storage real (em DEV,
 * storage/app/private/projects é o Runaris-Vault).
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected string $tmpStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpStorage = sys_get_temp_dir() . '/runaris-test-' . uniqid();
        File::makeDirectory($this->tmpStorage . '/app/private/projects', 0755, true);
        $this->app->useStoragePath($this->tmpStorage);
        // Igual à produção: o disco local aponta para storage/app/private.
        config(['filesystems.disks.local.root' => $this->tmpStorage . '/app/private']);
        file_put_contents($this->tmpStorage . '/install.lock', '{}');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmpStorage);
        parent::tearDown();
    }

    public function test_passos_do_instalador_somem_depois_de_instalado(): void
    {
        $this->postJson('/install/admin', [
            'name' => 'Intruso', 'email' => 'x@x.test', 'use_password' => 0,
        ])->assertNotFound();
        $this->postJson('/install/finalize')->assertNotFound();
        $this->postJson('/install/ai', ['gemini_api_key' => 'k'])->assertNotFound();

        $this->assertSame(0, User::count());
        $this->get('/install')->assertRedirect('/');
    }

    public function test_instalador_funciona_antes_da_instalacao(): void
    {
        unlink($this->tmpStorage . '/install.lock');

        $this->get('/install/requirements')->assertOk();
    }

    public function test_passos_do_factory_reset_exigem_autorizacao(): void
    {
        // Sem login: nem a tela de progresso abre.
        $this->post('/settings/factory-reset')->assertForbidden();

        // Logado, mas sem passar pela tela com senha.
        $this->actingAs(User::factory()->create());
        $this->postJson('/settings/factory-reset/step-files')->assertForbidden();
        $this->postJson('/settings/factory-reset/step-database')->assertForbidden();
        $this->postJson('/settings/factory-reset/step-finalize')->assertForbidden();

        $this->assertFileExists($this->tmpStorage . '/install.lock');
        $this->assertDirectoryExists($this->tmpStorage . '/app/private/projects');
    }

    public function test_dev_reset_nao_aceita_get(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/dev/reset')->assertStatus(405);
    }

    public function test_backup_completo_inclui_manuscritos(): void
    {
        $project = $this->tmpStorage . '/app/private/projects/p1';
        File::makeDirectory("$project/manuscript", 0755, true);
        File::makeDirectory("$project/snapshots", 0755, true);
        file_put_contents("$project/manuscript/cena.md", '# Cena');
        file_put_contents("$project/snapshots/Snapshot_1.zip", 'zip');

        $path = app(BackupService::class)->createSnapshot();
        $this->assertIsString($path);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $this->assertNotFalse($zip->locateName('projects/p1/manuscript/cena.md'));
        $this->assertFalse($zip->locateName('projects/p1/snapshots/Snapshot_1.zip'));
        $zip->close();
    }
}
