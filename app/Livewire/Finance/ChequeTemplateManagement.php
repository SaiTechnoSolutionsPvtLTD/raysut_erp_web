<?php

namespace App\Livewire\Finance;

use App\Livewire\Finance\Concerns\HasFinanceNotifications;
use App\Models\AuditLog;
use App\Models\ChequeTemplate;
use App\Services\ChequePrintService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class ChequeTemplateManagement extends Component
{
    use AuthorizesRequests, HasFinanceNotifications, WithFileUploads, WithPagination;

    public const FIELD_LABELS = [
        'date' => 'Date',
        'payee' => 'Payee Name',
        'amount_words_line1' => 'Amount in Words (Line 1)',
        'amount_words_line2' => 'Amount in Words (Line 2)',
        'amount_rials' => 'Amount Rials (Split Mode)',
        'amount_baisa' => 'Amount Baisa (Split Mode)',
        'amount_figures' => 'Amount in Figures (Single Box)',
        'crossing_text' => 'Crossing Stamp Text',
        'strike_or_bearer' => 'Strike Or Bearer',
    ];

    public string $search = '';

    public string $status_filter = '';

    public string $actionError = '';

    // Designer Create / Edit modal state
    public bool $showDesignerModal = false;

    public bool $isEdit = false;

    #[Locked]
    public ?int $editingTemplateId = null;

    public string $template_name = '';

    public string $bank_name = '';

    public string $branch_name = '';

    public string $width_mm = '188.00';

    public string $height_mm = '80.00';

    public string $amount_mode = 'SPLIT';

    public string $date_format = 'd/m/Y';

    public string $default_print_mode = 'LEAF';

    public float $nudge_x_mm = 0.0;

    public float $nudge_y_mm = 0.0;

    public bool $is_active = true;

    public ?string $image_path = null;

    public ?int $image_width_px = null;

    public ?int $image_height_px = null;

    public $imageUpload = null;

    public ?string $processedImageDataUrl = null;

    public array $fields = [];

    public string $selectedFieldKey = 'payee';

    // Duplicate modal state
    public bool $showDuplicateModal = false;

    #[Locked]
    public ?int $duplicatingId = null;

    public string $duplicate_template_name = '';

    public string $duplicate_branch_name = '';

    // Status toggle confirmation modal state
    public bool $showToggleModal = false;

    #[Locked]
    public ?int $togglingId = null;

    #[Locked]
    public string $togglingLabel = '';

    #[Locked]
    public bool $togglingNextActive = false;

    // Delete confirmation modal state
    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingId = null;

    #[Locked]
    public string $deletingLabel = '';

    public function mount(): void
    {
        $this->authorize('viewAny', ChequeTemplate::class);
        $this->fields = ChequePrintService::defaultFields();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status_filter']);
        $this->actionError = '';
        $this->resetPage();
    }

    public function updatedAmountMode(string $value): void
    {
        $mode = strtoupper($value) === 'SINGLE' ? 'single' : 'split';
        $this->fields = app(ChequePrintService::class)->normalizeFields($this->fields, $mode);
    }

    public function updatedWidthMm($value): void
    {
        $w = (float) $value;
        if ($w >= 80 && $w <= 350 && $this->image_width_px && $this->image_height_px) {
            $calcH = round($w * ($this->image_height_px / $this->image_width_px), 2);
            if ($calcH >= 40 && $calcH <= 200) {
                $this->height_mm = number_format($calcH, 2, '.', '');
            }
        }
    }

    public function updatedImageUpload(): void
    {
        $this->validateOnly('imageUpload', [
            'imageUpload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ]);

        $this->processedImageDataUrl = null;
        if ($this->imageUpload && method_exists($this->imageUpload, 'getRealPath')) {
            $size = @getimagesize($this->imageUpload->getRealPath());
            if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
                $this->image_width_px = (int) $size[0];
                $this->image_height_px = (int) $size[1];
                $this->recalculateHeightFromAspectRatio();
            }
        }
    }

    public function applyClientImageData(string $dataUrl, int $pixelWidth, int $pixelHeight): void
    {
        if (! str_starts_with($dataUrl, 'data:image/')) {
            $this->notifyError('Invalid Image', 'Processed image payload is invalid.');

            return;
        }

        if (strlen($dataUrl) > 14_500_000) {
            $this->notifyError('Image Too Large', 'Processed image exceeds the 10 MB limit.');

            return;
        }

        $this->processedImageDataUrl = $dataUrl;
        $this->imageUpload = null;
        if ($pixelWidth > 0 && $pixelHeight > 0) {
            $this->image_width_px = $pixelWidth;
            $this->image_height_px = $pixelHeight;
            $this->recalculateHeightFromAspectRatio();
        }
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', ChequeTemplate::class);
        $this->resetDesigner();
        $this->isEdit = false;
        $this->showDesignerModal = true;
    }

    public function openEditModal(int $id, ChequePrintService $service): void
    {
        $template = ChequeTemplate::findOrFail($id);
        $this->authorize('update', $template);
        $this->resetValidation();
        $this->actionError = '';

        $this->isEdit = true;
        $this->editingTemplateId = $template->template_id;
        $this->template_name = $template->template_name;
        $this->bank_name = $template->bank_name;
        $this->branch_name = (string) ($template->branch_name ?? '');
        $this->width_mm = number_format((float) $template->width_mm, 2, '.', '');
        $this->height_mm = number_format((float) $template->height_mm, 2, '.', '');
        $this->amount_mode = strtoupper((string) $template->amount_mode) === 'SINGLE' ? 'SINGLE' : 'SPLIT';
        $this->date_format = (string) ($template->date_format ?: 'd/m/Y');
        $this->default_print_mode = strtoupper((string) $template->default_print_mode) === 'FULL' ? 'FULL' : 'LEAF';
        $this->nudge_x_mm = round((float) $template->nudge_x_mm, 2);
        $this->nudge_y_mm = round((float) $template->nudge_y_mm, 2);
        $this->is_active = (bool) $template->is_active;
        $this->image_path = $template->image_path;
        $this->image_width_px = $template->image_width_px;
        $this->image_height_px = $template->image_height_px;
        $this->imageUpload = null;
        $this->processedImageDataUrl = null;
        $this->fields = $service->normalizeFields(is_array($template->fields) ? $template->fields : [], strtolower($this->amount_mode));
        $this->selectedFieldKey = 'payee';
        $this->showDesignerModal = true;
    }

    public function closeDesignerModal(): void
    {
        $this->showDesignerModal = false;
        $this->resetDesigner();
    }

    public function nudge(float $dxMm, float $dyMm): void
    {
        $this->nudge_x_mm = round(max(-20.0, min(20.0, $this->nudge_x_mm + $dxMm)), 2);
        $this->nudge_y_mm = round(max(-20.0, min(20.0, $this->nudge_y_mm + $dyMm)), 2);
    }

    public function resetNudge(): void
    {
        $this->nudge_x_mm = 0.0;
        $this->nudge_y_mm = 0.0;
    }

    public function save(ChequePrintService $service): void
    {
        $existing = null;
        if ($this->isEdit && $this->editingTemplateId) {
            $existing = ChequeTemplate::findOrFail($this->editingTemplateId);
            $this->authorize('update', $existing);
        } else {
            $this->authorize('create', ChequeTemplate::class);
        }

        $this->resetValidation();
        $this->actionError = '';
        $this->template_name = trim($this->template_name);
        $this->bank_name = trim($this->bank_name);
        $this->branch_name = trim($this->branch_name);
        $this->amount_mode = strtoupper(trim($this->amount_mode)) === 'SINGLE' ? 'SINGLE' : 'SPLIT';
        $this->default_print_mode = strtoupper(trim($this->default_print_mode)) === 'FULL' ? 'FULL' : 'LEAF';

        $this->validateWithToast([
            'template_name' => ['required', 'string', 'max:150'],
            'bank_name' => ['required', 'string', 'max:150'],
            'branch_name' => ['nullable', 'string', 'max:150'],
            'width_mm' => ['required', 'numeric', 'min:80', 'max:350'],
            'height_mm' => ['required', 'numeric', 'min:40', 'max:200'],
            'amount_mode' => ['required', Rule::in(ChequeTemplate::AMOUNT_MODES)],
            'date_format' => ['required', Rule::in(array_keys(ChequePrintService::SUPPORTED_DATE_FORMATS))],
            'default_print_mode' => ['required', Rule::in(ChequeTemplate::PRINT_MODES)],
            'nudge_x_mm' => ['numeric', 'min:-20', 'max:20'],
            'nudge_y_mm' => ['numeric', 'min:-20', 'max:20'],
            'is_active' => ['boolean'],
            'imageUpload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
        ]);

        $imagePath = $this->image_path;
        $imgWidth = $this->image_width_px;
        $imgHeight = $this->image_height_px;
        $oldPathToDelete = null;

        if ($this->processedImageDataUrl) {
            if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/', $this->processedImageDataUrl, $matches)) {
                $this->notifyError('Invalid Image', 'Unsupported processed image format.');

                return;
            }
            $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
            $binary = base64_decode($matches[2], true);
            if ($binary === false || strlen($binary) > 10 * 1024 * 1024) {
                $this->notifyError('Invalid Image', 'Processed image is corrupted or exceeds 10 MB.');

                return;
            }
            $size = @getimagesizefromstring($binary);
            if (! is_array($size) || $size[0] <= 0 || $size[1] <= 0) {
                $this->notifyError('Invalid Image', 'Processed file is not a valid image.');

                return;
            }
            $newPath = 'cheque-templates/' . Str::uuid()->toString() . '.' . $ext;
            Storage::disk('local')->put($newPath, $binary);
            if ($imagePath && $imagePath !== $newPath) {
                $oldPathToDelete = $imagePath;
            }
            $imagePath = $newPath;
            $imgWidth = (int) $size[0];
            $imgHeight = (int) $size[1];
        } elseif ($this->imageUpload) {
            $newPath = $this->imageUpload->store('cheque-templates', 'local');
            $size = @getimagesize(Storage::disk('local')->path($newPath));
            if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
                $imgWidth = (int) $size[0];
                $imgHeight = (int) $size[1];
            }
            if ($imagePath && $imagePath !== $newPath) {
                $oldPathToDelete = $imagePath;
            }
            $imagePath = $newPath;
        }

        $normalizedFields = $service->normalizeFields($this->fields, strtolower($this->amount_mode));

        $payload = [
            'template_name' => $this->template_name,
            'bank_name' => $this->bank_name,
            'branch_name' => $this->branch_name !== '' ? $this->branch_name : null,
            'image_path' => $imagePath,
            'image_width_px' => $imgWidth,
            'image_height_px' => $imgHeight,
            'width_mm' => round((float) $this->width_mm, 2),
            'height_mm' => round((float) $this->height_mm, 2),
            'amount_mode' => $this->amount_mode,
            'date_format' => $this->date_format,
            'default_print_mode' => $this->default_print_mode,
            'nudge_x_mm' => round((float) $this->nudge_x_mm, 2),
            'nudge_y_mm' => round((float) $this->nudge_y_mm, 2),
            'fields' => $normalizedFields,
            'is_active' => (bool) $this->is_active,
        ];

        try {
            DB::transaction(function () use ($existing, $payload) {
                if ($existing) {
                    $existing->update($payload);
                    $action = 'UPDATE_CHEQUE_TEMPLATE';
                    $recordId = $existing->template_id;
                } else {
                    $payload['created_by'] = auth()->id();
                    $created = ChequeTemplate::create($payload);
                    $action = 'CREATE_CHEQUE_TEMPLATE';
                    $recordId = $created->template_id;
                }

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => $action,
                    'record_table' => 'cheque_templates',
                    'record_id' => $recordId,
                    'details_json' => [
                        'template_name' => $payload['template_name'],
                        'bank_name' => $payload['bank_name'],
                        'branch_name' => $payload['branch_name'],
                        'width_mm' => $payload['width_mm'],
                        'height_mm' => $payload['height_mm'],
                        'amount_mode' => $payload['amount_mode'],
                        'default_print_mode' => $payload['default_print_mode'],
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });

            if ($oldPathToDelete && Storage::disk('local')->exists($oldPathToDelete)) {
                $stillReferenced = ChequeTemplate::where('image_path', $oldPathToDelete)->exists();
                if (! $stillReferenced) {
                    Storage::disk('local')->delete($oldPathToDelete);
                }
            }
        } catch (\Throwable $e) {
            $this->notifyError('Save Failed', 'Could not save cheque template: ' . $e->getMessage());

            return;
        }

        $savedName = $this->template_name;
        $isUpdate = (bool) $existing;
        $this->closeDesignerModal();

        $this->dispatch(
            'notify',
            type: 'success',
            title: $isUpdate ? 'Template Updated' : 'Template Created',
            message: "Cheque template '{$savedName}' saved successfully."
        );
    }

    public function openDuplicateModal(int $id): void
    {
        $this->authorize('create', ChequeTemplate::class);
        $source = ChequeTemplate::findOrFail($id);
        $this->resetValidation();

        $this->duplicatingId = $source->template_id;
        $this->duplicate_template_name = "{$source->template_name} (Copy)";
        $this->duplicate_branch_name = (string) ($source->branch_name ?? '');
        $this->showDuplicateModal = true;
    }

    public function closeDuplicateModal(): void
    {
        $this->showDuplicateModal = false;
        $this->duplicatingId = null;
        $this->duplicate_template_name = '';
        $this->duplicate_branch_name = '';
    }

    public function executeDuplicate(?int $templateId = null, ?string $newName = null, ?string $newBranch = null): void
    {
        $this->authorize('create', ChequeTemplate::class);

        $sourceId = $templateId ?? $this->duplicatingId;
        if (! $sourceId) {
            return;
        }

        $source = ChequeTemplate::findOrFail($sourceId);
        $name = trim($newName ?? $this->duplicate_template_name);
        if ($name === '') {
            $name = "{$source->template_name} (Copy)";
        }
        $branch = trim($newBranch ?? $this->duplicate_branch_name);

        if ($templateId === null) {
            $this->duplicate_template_name = $name;
            $this->validateWithToast([
                'duplicate_template_name' => ['required', 'string', 'max:150'],
                'duplicate_branch_name' => ['nullable', 'string', 'max:150'],
            ]);
        }

        try {
            DB::transaction(function () use ($source, $name, $branch) {
                $copiedImagePath = null;
                if ($source->image_path && Storage::disk('local')->exists($source->image_path)) {
                    $ext = pathinfo($source->image_path, PATHINFO_EXTENSION) ?: 'png';
                    $copiedImagePath = 'cheque-templates/' . Str::uuid()->toString() . '.' . $ext;
                    Storage::disk('local')->copy($source->image_path, $copiedImagePath);
                }

                $clone = ChequeTemplate::create([
                    'template_name' => $name,
                    'bank_name' => $source->bank_name,
                    'branch_name' => $branch !== '' ? $branch : null,
                    'image_path' => $copiedImagePath,
                    'image_width_px' => $source->image_width_px,
                    'image_height_px' => $source->image_height_px,
                    'width_mm' => $source->width_mm,
                    'height_mm' => $source->height_mm,
                    'amount_mode' => $source->amount_mode,
                    'date_format' => $source->date_format,
                    'fields' => $source->fields,
                    'nudge_x_mm' => $source->nudge_x_mm,
                    'nudge_y_mm' => $source->nudge_y_mm,
                    'default_print_mode' => $source->default_print_mode,
                    'is_active' => true,
                    'created_by' => auth()->id(),
                ]);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'module_name' => 'Finance — Core Accounting',
                    'action' => 'DUPLICATE_CHEQUE_TEMPLATE',
                    'record_table' => 'cheque_templates',
                    'record_id' => $clone->template_id,
                    'details_json' => [
                        'source_template_id' => $source->template_id,
                        'template_name' => $clone->template_name,
                        'branch_name' => $clone->branch_name,
                    ],
                    'ip_address' => request()?->ip() ?? '127.0.0.1',
                ]);
            });
        } catch (\Throwable $e) {
            $this->notifyError('Duplicate Failed', 'Could not duplicate cheque template: ' . $e->getMessage());

            return;
        }

        $this->closeDuplicateModal();
        $this->dispatch('notify', type: 'success', title: 'Template Duplicated', message: "Created copy '{$name}'.");
    }

    public function confirmToggleStatus(int $id): void
    {
        $template = ChequeTemplate::findOrFail($id);
        $this->authorize('update', $template);

        $this->togglingId = $template->template_id;
        $this->togglingLabel = $template->template_name;
        $this->togglingNextActive = ! (bool) $template->is_active;
        $this->showToggleModal = true;
    }

    public function closeToggleModal(): void
    {
        $this->showToggleModal = false;
        $this->togglingId = null;
        $this->togglingLabel = '';
        $this->togglingNextActive = false;
    }

    public function executeToggleStatus(): void
    {
        if (! $this->togglingId) {
            return;
        }

        $template = ChequeTemplate::findOrFail($this->togglingId);
        $this->authorize('update', $template);
        $nextActive = ! (bool) $template->is_active;

        DB::transaction(function () use ($template, $nextActive) {
            $template->update(['is_active' => $nextActive]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Finance — Core Accounting',
                'action' => $nextActive ? 'ACTIVATE_CHEQUE_TEMPLATE' : 'DEACTIVATE_CHEQUE_TEMPLATE',
                'record_table' => 'cheque_templates',
                'record_id' => $template->template_id,
                'details_json' => [
                    'template_name' => $template->template_name,
                    'is_active' => $nextActive,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);
        });

        $name = $template->template_name;
        $this->closeToggleModal();
        $this->dispatch('notify', type: 'success', title: 'Status Updated', message: "{$name} marked " . ($nextActive ? 'Active' : 'Inactive') . '.');
    }

    public function confirmDelete(int $id): void
    {
        $template = ChequeTemplate::findOrFail($id);
        $this->actionError = '';

        if ($template->isUsed()) {
            $msg = "Cannot delete '{$template->template_name}' because it is assigned to one or more bank accounts. Deactivate it instead.";
            $this->actionError = $msg;
            $this->notifyError('Cannot Delete Template', $msg);

            return;
        }

        $this->authorize('delete', $template);

        $this->deletingId = $template->template_id;
        $this->deletingLabel = $template->template_name;
        $this->showDeleteModal = true;
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingId = null;
        $this->deletingLabel = '';
    }

    public function executeDelete(?int $templateId = null): void
    {
        $id = $templateId ?? $this->deletingId;
        if (! $id) {
            return;
        }

        $template = ChequeTemplate::findOrFail($id);

        if ($template->isUsed()) {
            $msg = "Cannot delete '{$template->template_name}' because it is assigned to a bank account.";
            $this->actionError = $msg;
            $this->notifyError('Cannot Delete Template', $msg);
            $this->closeDeleteModal();

            return;
        }

        $this->authorize('delete', $template);

        $name = $template->template_name;
        $imagePath = $template->image_path;

        DB::transaction(function () use ($template) {
            AuditLog::create([
                'user_id' => auth()->id(),
                'module_name' => 'Finance — Core Accounting',
                'action' => 'DELETE_CHEQUE_TEMPLATE',
                'record_table' => 'cheque_templates',
                'record_id' => $template->template_id,
                'details_json' => [
                    'template_name' => $template->template_name,
                    'bank_name' => $template->bank_name,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            $template->delete();
        });

        if ($imagePath && Storage::disk('local')->exists($imagePath)) {
            $stillUsed = ChequeTemplate::where('image_path', $imagePath)->exists();
            if (! $stillUsed) {
                Storage::disk('local')->delete($imagePath);
            }
        }

        $this->closeDeleteModal();
        $this->dispatch('notify', type: 'success', title: 'Template Deleted', message: "Cheque template '{$name}' deleted.");
    }

    protected function recalculateHeightFromAspectRatio(): void
    {
        $w = (float) $this->width_mm;
        if ($w >= 80 && $w <= 350 && $this->image_width_px && $this->image_height_px) {
            $calcH = round($w * ($this->image_height_px / $this->image_width_px), 2);
            if ($calcH >= 40 && $calcH <= 200) {
                $this->height_mm = number_format($calcH, 2, '.', '');
            }
        }
    }

    protected function resetDesigner(): void
    {
        $this->resetValidation();
        $this->actionError = '';
        $this->isEdit = false;
        $this->editingTemplateId = null;
        $this->template_name = '';
        $this->bank_name = '';
        $this->branch_name = '';
        $this->width_mm = '188.00';
        $this->height_mm = '80.00';
        $this->amount_mode = 'SPLIT';
        $this->date_format = 'd/m/Y';
        $this->default_print_mode = 'LEAF';
        $this->nudge_x_mm = 0.0;
        $this->nudge_y_mm = 0.0;
        $this->is_active = true;
        $this->image_path = null;
        $this->image_width_px = null;
        $this->image_height_px = null;
        $this->imageUpload = null;
        $this->processedImageDataUrl = null;
        $this->fields = ChequePrintService::defaultFields();
        $this->selectedFieldKey = 'payee';
    }

    public function render()
    {
        $this->authorize('viewAny', ChequeTemplate::class);

        $templates = ChequeTemplate::query()
            ->withCount('bankAccounts')
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('template_name', 'like', $term)
                        ->orWhere('bank_name', 'like', $term)
                        ->orWhere('branch_name', 'like', $term);
                });
            })
            ->when($this->status_filter !== '', function ($q) {
                $q->where('is_active', $this->status_filter === 'active');
            })
            ->orderBy('bank_name')
            ->orderBy('template_name')
            ->paginate(15);

        return view('livewire.finance.cheque-template-management', [
            'templates' => $templates,
            'fieldLabels' => self::FIELD_LABELS,
            'supportedDateFormats' => ChequePrintService::SUPPORTED_DATE_FORMATS,
        ])->layout('layouts.app');
    }
}
