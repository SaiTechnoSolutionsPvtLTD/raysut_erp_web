<?php

namespace App\Livewire\Harbor;

use App\Models\HarborRequisition;
use App\Services\HarborRequisitionService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

class HarborRequisitionShow extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $requisitionId;

    public bool $showRejectModal = false;
    public string $reject_reason = '';

    public function mount(int $id): void
    {
        $this->requisitionId = $id;
        $this->authorize('view', $this->requisition);
    }

    public function getRequisitionProperty(): HarborRequisition
    {
        return HarborRequisition::with([
            'vessel',
            'agentCustomer',
            'branch',
            'requestedBy',
            'approvedBy',
            'items.product',
        ])->findOrFail($this->requisitionId);
    }

    public function submitRequisition(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to submit requisitions.');
            return;
        }

        try {
            $service->submit($this->requisition, $user);
            $this->dispatch('notify', type: 'success', message: "Requisition {$this->requisition->requisition_no} submitted for approval.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function approveRequisition(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to approve harbor requisitions.');
            return;
        }

        try {
            $service->approve($this->requisition, $user);
            $this->dispatch('notify', type: 'success', message: "Requisition {$this->requisition->requisition_no} approved successfully.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function issueRequisition(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to issue harbor requisitions.');
            return;
        }

        try {
            $service->issue($this->requisition, $user);
            $this->dispatch('notify', type: 'success', message: "Requisition {$this->requisition->requisition_no} issued to vessel successfully.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function openRejectModal(): void
    {
        $this->reject_reason = '';
        $this->showRejectModal = true;
    }

    public function confirmReject(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'APPROVE')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to reject harbor requisitions.');
            return;
        }

        if (empty(trim($this->reject_reason))) {
            $this->dispatch('notify', type: 'error', message: 'Rejection reason is required.');
            return;
        }

        try {
            $service->reject($this->requisition, $this->reject_reason, $user);
            $this->showRejectModal = false;
            $this->reject_reason = '';
            $this->dispatch('notify', type: 'warning', message: "Requisition {$this->requisition->requisition_no} rejected.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function cancelRequisition(HarborRequisitionService $service): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('Harbor, Grocery & E-Commerce', 'EDIT')) {
            $this->dispatch('notify', type: 'error', message: 'You do not have permission to cancel requisitions.');
            return;
        }

        try {
            $service->cancel($this->requisition, $user);
            $this->dispatch('notify', type: 'info', message: "Requisition {$this->requisition->requisition_no} cancelled.");
        } catch (\Throwable $e) {
            $this->dispatch('notify', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.harbor.harbor-requisition-show', [
            'requisition' => $this->requisition,
        ])->layout('layouts.app');
    }
}
