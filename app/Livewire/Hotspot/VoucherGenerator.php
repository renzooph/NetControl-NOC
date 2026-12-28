<?php

namespace App\Livewire\Hotspot;

use App\Models\Router;
use App\Models\VoucherBatch;
use App\Models\VoucherImport;
use App\Models\VoucherProfile;
use App\Services\Voucher\VoucherGeneratorService;
use App\Services\Voucher\VoucherImportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Generator & Import Voucher')]
class VoucherGenerator extends Component
{
    public string $tab = 'generate'; // generate, manual, import

    // Custom Manual Voucher ("Suka-Suka Admin")
    public string $manualCode = '';

    public string $manualPassword = '';

    public int $manualPriceIdr = 10000;

    public ?float $manualDownloadMbps = 10.0;

    public ?float $manualUploadMbps = 5.0;

    public int $manualSharedUsers = 1;

    public string $manualExpiresAt = '';

    public ?int $manualValidityHours = null;

    public string $manualComment = 'Custom Manual TRINET';

    public bool $manualSyncNow = true;

    public ?int $profileId = null;

    public ?int $routerId = null;

    public int $quantity = 10;

    public string $prefix = 'VC';

    public int $codeLength = 8;

    public string $charsetType = 'alphanumeric';

    public string $passwordMode = 'same_as_username';

    public string $comment = '';

    public bool $syncToRouter = true;

    /** @var array<int, array{username: string, password: string}> */
    public array $previewCodes = [];

    // Mikhmon CSV Importer
    public string $csvText = '';

    public string $csvFilename = 'mikhmon-export.csv';

    public ?int $importFallbackProfileId = null;

    public int $colUsername = 0;

    public ?int $colPassword = 1;

    public ?int $colProfile = 2;

    public ?int $colComment = 3;

    public ?array $csvPreview = null;

    public function mount(): void
    {
        $this->profileId = VoucherProfile::query()->where('is_active', true)->value('id');
        $this->importFallbackProfileId = $this->profileId;
        $this->routerId = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
    }

    public function buildPreview(VoucherGeneratorService $generator): void
    {
        $this->previewCodes = $generator->preview($this->prefix, $this->codeLength, $this->charsetType, $this->passwordMode, 5);
    }

    public function createManualVoucher(VoucherGeneratorService $generator): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.generate'), 403);

        $this->validate([
            'manualCode' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'manualPriceIdr' => ['required', 'integer', 'min:0'],
            'manualSharedUsers' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        try {
            $v = $generator->createCustomManualVoucher([
                'username' => $this->manualCode,
                'password' => $this->manualPassword,
                'voucher_profile_id' => $this->profileId,
                'router_id' => $this->routerId,
                'price_idr' => $this->manualPriceIdr,
                'custom_download_mbps' => $this->manualDownloadMbps,
                'custom_upload_mbps' => $this->manualUploadMbps,
                'shared_users' => $this->manualSharedUsers,
                'expires_at' => $this->manualExpiresAt ?: null,
                'validity_hours' => $this->manualValidityHours,
                'comment' => $this->manualComment,
                'sync_to_router' => $this->manualSyncNow,
            ], auth()->user());

            $this->reset(['manualCode', 'manualPassword', 'manualExpiresAt']);
            $this->dispatch('noc-toast', message: "Kode manual {$v->username} berhasil dibuat (sync: {$v->sync_status}).", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function generate(VoucherGeneratorService $generator): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.generate'), 403);

        $this->validate([
            'profileId' => ['required', 'integer', 'exists:voucher_profiles,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'codeLength' => ['required', 'integer', 'min:6', 'max:12'],
            'charsetType' => ['required', 'in:numeric,lowercase,alphanumeric'],
            'passwordMode' => ['required', 'in:same_as_username,random'],
        ]);

        try {
            $profile = VoucherProfile::query()->findOrFail($this->profileId);
            $batch = $generator->generateBatch($profile, $this->quantity, [
                'router_id' => $this->routerId,
                'prefix' => $this->prefix,
                'code_length' => $this->codeLength,
                'charset_type' => $this->charsetType,
                'password_mode' => $this->passwordMode,
                'comment' => $this->comment,
            ], auth()->user(), $this->syncToRouter);

            $this->dispatch('noc-toast', message: "Batch {$batch->batch_code} ({$batch->quantity} voucher) berhasil diproses ({$batch->status}).", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function previewImportCsv(VoucherImportService $importer): void
    {
        if (trim($this->csvText) === '') {
            $this->dispatch('noc-toast', message: 'Tempelkan isi CSV terlebih dahulu.', type: 'warning');

            return;
        }
        $this->csvPreview = $importer->previewCsv($this->csvText);
    }

    public function executeImportCsv(VoucherImportService $importer): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.generate'), 403);

        if (trim($this->csvText) === '') {
            $this->dispatch('noc-toast', message: 'CSV kosong.', type: 'error');

            return;
        }

        $fallback = $this->importFallbackProfileId ? VoucherProfile::query()->find($this->importFallbackProfileId) : null;
        $router = $this->routerId ? Router::query()->find($this->routerId) : null;

        $record = $importer->importCsv(
            csvContent: $this->csvText,
            filename: $this->csvFilename ?: 'mikhmon-import.csv',
            columnMap: [
                'username' => $this->colUsername,
                'password' => $this->colPassword,
                'profile' => $this->colProfile,
                'comment' => $this->colComment,
            ],
            fallbackProfile: $fallback,
            router: $router,
            actor: auth()->user(),
        );

        $this->csvText = '';
        $this->csvPreview = null;
        $this->dispatch('noc-toast', message: "Import selesai: {$record->imported_rows} masuk, {$record->duplicate_rows} duplikat, {$record->failed_rows} gagal.", type: 'success');
    }

    public function render()
    {
        return view('livewire.hotspot.voucher-generator', [
            'profiles' => VoucherProfile::query()->where('is_archived', false)->orderBy('price_idr')->get(),
            'routers' => Router::query()->orderByDesc('is_primary')->get(),
            'batches' => VoucherBatch::query()->with(['profile', 'router'])->latest('id')->limit(15)->get(),
            'imports' => VoucherImport::query()->latest('id')->limit(10)->get(),
        ]);
    }
}
