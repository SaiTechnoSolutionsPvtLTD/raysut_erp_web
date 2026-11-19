<?php

namespace App\Livewire\Concerns;

use App\Exports\MasterData\MasterExport;
use App\Exports\MasterData\MasterTemplateExport;
use App\Imports\MasterData\BaseMasterImport;
use App\Support\MasterData\MasterDefinition;
use Illuminate\Support\Facades\Auth;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HasBulkImportExport
{
    use WithFileUploads;

    public $bulkImportFile = null;
    public bool $showImportModal = false;
    public ?array $importPreview = null;
    public ?string $importErrorToken = null;
    public bool $isImporting = false;

    public function getMasterKey(): string
    {
        if (property_exists($this, 'activeMasterType') && !empty($this->activeMasterType)) {
            return $this->activeMasterType;
        }
        if (property_exists($this, 'masterKey') && !empty($this->masterKey)) {
            return $this->masterKey;
        }
        if (property_exists($this, 'activeTab') && !empty($this->activeTab) && $this->activeTab !== 'conversions') {
            return $this->activeTab;
        }
        return 'products';
    }

    protected function checkBulkPermission(string $action): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(401);
        }

        if ($user->hasRole('Super Admin') || $user->hasRole('HQ Admin') || $user->hasRole('Branch Admin')) {
            return;
        }

        $masterKey = $this->getMasterKey();
        $def = MasterDefinition::get($masterKey);
        $module = $def->getPermissionModule();

        if ($action === 'EXPORT') {
            if (!$user->hasPermission($module, 'EXPORT') && !$user->hasPermission($module, 'VIEW')) {
                abort(403, 'Unauthorized to export master data.');
            }
        } else {
            if (!$user->hasPermission($module, 'CREATE')) {
                abort(403, 'Unauthorized to import master data.');
            }
        }
    }

    public function openImportModal(): void
    {
        $this->checkBulkPermission('IMPORT');
        $this->reset(['bulkImportFile', 'importPreview', 'importErrorToken', 'isImporting']);
        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        $this->showImportModal = false;
        $this->reset(['bulkImportFile', 'importPreview', 'importErrorToken', 'isImporting']);
    }

    public function updatedBulkImportFile(): void
    {
        $this->checkBulkPermission('IMPORT');
        $this->validate([
            'bulkImportFile' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        $this->runImportPreview();
    }

    public function runImportPreview(): void
    {
        $this->checkBulkPermission('IMPORT');
        if (!$this->bulkImportFile) {
            return;
        }

        $masterKey = $this->getMasterKey();
        $importer = BaseMasterImport::for($masterKey);

        $path = $this->bulkImportFile->getRealPath();
        $this->importPreview = $importer->preview($path);

        if (!empty($this->importPreview['errors'])) {
            $token = 'import_errors_' . uniqid();
            session()->put($token, [
                'master' => $masterKey,
                'errors' => $this->importPreview['errors'],
                'timestamp' => now()->toIso8601String(),
            ]);
            $this->importErrorToken = $token;
        }
    }

    public function confirmImport(): void
    {
        $this->checkBulkPermission('IMPORT');
        if (!$this->bulkImportFile) {
            $this->dispatch('notify', type: 'error', title: 'Import Failed', message: 'No file uploaded for import.');
            return;
        }

        $this->isImporting = true;
        $masterKey = $this->getMasterKey();
        $importer = BaseMasterImport::for($masterKey);

        try {
            $path = $this->bulkImportFile->getRealPath();
            $result = $importer->commit($path, Auth::id());

            $msg = "Import completed: {$result['created']} created, {$result['updated']} updated";
            if ($result['skipped'] > 0) {
                $msg .= ", {$result['skipped']} skipped";
            }
            if (!empty($result['errors'])) {
                $msg .= ", " . count($result['errors']) . " errors";
            }

            $this->showImportModal = false;
            $this->reset(['bulkImportFile', 'importPreview', 'importErrorToken']);

            $this->dispatch('notify', type: empty($result['errors']) ? 'success' : 'warning', title: 'Import Finished', message: $msg);

            if (method_exists($this, 'resetPage')) {
                $this->resetPage();
            }
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', title: 'Import Error', message: $e->getMessage());
        } finally {
            $this->isImporting = false;
        }
    }

    public function exportMaster(string $format = 'xlsx')
    {
        $this->checkBulkPermission('EXPORT');
        $masterKey = $this->getMasterKey();
        $search = property_exists($this, 'search') ? $this->search : null;
        $status = property_exists($this, 'statusFilter') ? $this->statusFilter : null;

        $filename = "{$masterKey}_" . date('Y-m-d_His') . ".{$format}";
        return Excel::download(new MasterExport($masterKey, $search, $status), $filename);
    }

    public function downloadTemplate(string $format = 'xlsx')
    {
        $this->checkBulkPermission('IMPORT');
        $masterKey = $this->getMasterKey();
        $filename = "{$masterKey}_template.{$format}";
        return Excel::download(new MasterTemplateExport($masterKey), $filename);
    }

    public function downloadImportErrors(): StreamedResponse|BinaryFileResponse
    {
        $token = $this->importErrorToken;
        $data = session()->get($token, []);
        $errors = $data['errors'] ?? [];

        return response()->streamDownload(function () use ($errors) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Row', 'Column / Field', 'Error Reason', 'Raw Data Preview']);
            foreach ($errors as $err) {
                $raw = isset($err['raw']) ? (is_array($err['raw']) ? json_encode($err['raw']) : (string)$err['raw']) : '';
                fputcsv($handle, [$err['row'] ?? '', $err['column'] ?? '', $err['message'] ?? '', $raw]);
            }
            fclose($handle);
        }, "import_errors_" . date('Ymd_His') . ".csv", [
            'Content-Type' => 'text/csv',
        ]);
    }
}
