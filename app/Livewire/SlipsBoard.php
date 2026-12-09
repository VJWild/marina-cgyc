<?php

namespace App\Livewire;

use App\Models\Boat;
use App\Models\Sailing;
use App\Models\Slip;
use App\Models\Zone;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class SlipsBoard extends Component
{
    public string $search = '';
    public string $statusFilter = 'all'; // all | en_marina | de_viaje | free
    public array $collapsedZones = [];
    public ?int $selectedSlipId = null;
    public string $assignSearch = '';

    // Modal Confirmar Mudanza al Asignar
    public bool $showMoveConfirmModal = false;
    public ?int $pendingBoatId = null;

    // Modal Cambiar de Puesto
    public bool $showRelocateModal = false;
    public ?int $relocatingBoatId = null;
    public ?int $targetSlipId = null;

    // Modal Autorizar Zarpe
    public bool $showSailingModal = false;
    public ?int $sailingBoatId = null;
    public string $destination = '';
    public ?string $expectedReturnAt = null;

    // Modal Registrar Retorno
    public bool $showReturnModal = false;
    public ?int $returningBoatId = null;
    public ?int $returnSlipId = null;

    public function toggleZone(int $zoneId): void
    {
        if (in_array($zoneId, $this->collapsedZones)) {
            $this->collapsedZones = array_values(array_diff($this->collapsedZones, [$zoneId]));
        } else {
            $this->collapsedZones[] = $zoneId;
        }
    }

    public function selectSlip(int $slipId): void
    {
        $this->selectedSlipId = $slipId;
        $this->assignSearch = '';
    }

    public function closeSidePanel(): void
    {
        $this->selectedSlipId = null;
    }

    public function initiateAssignBoat(int $boatId): void
    {
        if (!$this->selectedSlipId) {
            return;
        }

        $boat = Boat::findOrFail($boatId);

        if ($boat->slip_id && $boat->slip_id !== $this->selectedSlipId) {
            $this->pendingBoatId = $boat->id;
            $this->showMoveConfirmModal = true;
            return;
        }

        $this->assignBoatToSelectedSlip($boat);
    }

    public function confirmMoveBoat(): void
    {
        if ($this->pendingBoatId && $this->selectedSlipId) {
            $boat = Boat::findOrFail($this->pendingBoatId);
            $this->assignBoatToSelectedSlip($boat);
        }

        $this->showMoveConfirmModal = false;
        $this->pendingBoatId = null;
    }

    protected function assignBoatToSelectedSlip(Boat $boat): void
    {
        $oldSlip = $boat->slip;
        $newSlip = Slip::findOrFail($this->selectedSlipId);

        // Si estaba en zarpe y se asigna directamente a un muelle, cerramos su zarpe activo
        if ($boat->navigation_status === 'de_viaje') {
            Sailing::where('boat_id', $boat->id)
                ->whereNull('returned_at')
                ->update(['returned_at' => now()]);
        }

        $boat->update([
            'slip_id' => $newSlip->id,
            'navigation_status' => 'en_marina',
        ]);

        if ($oldSlip && $oldSlip->id !== $newSlip->id) {
            $oldSlip->syncStatus();
        }
        $newSlip->syncStatus();

        session()->flash('status_message', "Embarcación {$boat->name} asignada al puesto #{$newSlip->code}.");
    }

    public function releaseBoat(int $boatId): void
    {
        $boat = Boat::findOrFail($boatId);
        $oldSlip = $boat->slip;

        $boat->update(['slip_id' => null]);

        if ($oldSlip) {
            $oldSlip->syncStatus();
        }

        session()->flash('status_message', "Puesto liberado: {$boat->name} quedó sin puesto asignado.");
    }

    public function openRelocateModal(int $boatId): void
    {
        $boat = Boat::findOrFail($boatId);
        $this->relocatingBoatId = $boat->id;
        $this->targetSlipId = $boat->slip_id;
        $this->showRelocateModal = true;
    }

    public function executeRelocateBoat(): void
    {
        $boat = Boat::findOrFail($this->relocatingBoatId);
        $oldSlip = $boat->slip;
        $newSlip = Slip::findOrFail($this->targetSlipId);

        $boat->update(['slip_id' => $newSlip->id]);

        if ($oldSlip && $oldSlip->id !== $newSlip->id) {
            $oldSlip->syncStatus();
        }
        $newSlip->syncStatus();

        $this->selectedSlipId = $newSlip->id;
        $this->showRelocateModal = false;
        $this->relocatingBoatId = null;

        session()->flash('status_message', "{$boat->name} fue reubicada en el puesto #{$newSlip->code}.");
    }

    public function openSailingModal(int $boatId): void
    {
        $this->resetValidation();
        $this->sailingBoatId = $boatId;
        $this->destination = '';
        $this->expectedReturnAt = null;
        $this->showSailingModal = true;
    }

    public function registerSailing(): void
    {
        $this->validate([
            'destination' => 'required|string|max:140',
            'expectedReturnAt' => 'nullable|date',
        ], [
            'destination.required' => 'Indique el destino de navegación.',
        ]);

        $boat = Boat::findOrFail($this->sailingBoatId);
        $originSlip = $boat->slip;

        // Cerrar cualquier zarpe previo abierto
        Sailing::where('boat_id', $boat->id)
            ->whereNull('returned_at')
            ->update(['returned_at' => now()]);

        // Guardar registro del zarpe recordando su muelle de origen
        Sailing::create([
            'boat_id' => $boat->id,
            'origin_slip_id' => $originSlip?->id,
            'destination' => strtoupper(trim($this->destination)),
            'departed_at' => now(),
            'expected_return_at' => $this->expectedReturnAt ?: null,
        ]);

        // Cambiar estado a 'de_viaje' y LIBERAR automáticamente el puesto
        $boat->update([
            'navigation_status' => 'de_viaje',
            'slip_id' => null,
        ]);

        if ($originSlip) {
            $originSlip->syncStatus();
        }

        $this->showSailingModal = false;
        $this->sailingBoatId = null;

        $slipCode = $originSlip ? " El puesto #{$originSlip->code} quedó disponible." : '';
        session()->flash('status_message', "Zarpe autorizado: {$boat->name} rumbo a " . strtoupper(trim($this->destination)) . ".{$slipCode}");
    }

    public function openReturnModal(int $boatId): void
    {
        $boat = Boat::with('activeSailing')->findOrFail($boatId);
        $this->returningBoatId = $boat->id;

        // Proponer su puesto de origen si existe, o el puesto seleccionado, o el primero disponible
        $this->returnSlipId = $boat->activeSailing?->origin_slip_id
            ?? $this->selectedSlipId
            ?? Slip::where('status', 'free')->orderBy('sort_order')->value('id')
            ?? Slip::orderBy('sort_order')->value('id');

        $this->showReturnModal = true;
    }

    public function registerReturn(): void
    {
        $boat = Boat::with('activeSailing')->findOrFail($this->returningBoatId);
        $oldSlip = $boat->slip;
        $newSlip = $this->returnSlipId ? Slip::find($this->returnSlipId) : null;

        if ($boat->activeSailing) {
            $boat->activeSailing->update([
                'returned_at' => now(),
            ]);
        }

        $boat->update([
            'navigation_status' => 'en_marina',
            'slip_id' => $newSlip?->id,
        ]);

        if ($oldSlip && $oldSlip->id !== $newSlip?->id) {
            $oldSlip->syncStatus();
        }
        if ($newSlip) {
            $newSlip->syncStatus();
            $this->selectedSlipId = $newSlip->id;
        }

        $this->showReturnModal = false;
        $this->returningBoatId = null;

        $msgSlip = $newSlip ? " y amarrada en el puesto #{$newSlip->code}" : '';
        session()->flash('status_message', "Retorno registrado: {$boat->name} está nuevamente en la marina{$msgSlip}.");
    }

    public function render()
    {
        $zones = Zone::orderBy('display_order')
            ->with(['slips' => function ($q) {
                $q->orderBy('sort_order')->with(['boats' => function ($bq) {
                    $bq->whereNull('deleted_at')->with('activeSailing');
                }]);
            }])
            ->get();

        $searchTerm = mb_strtolower(trim($this->search));

        $filteredZones = $zones->map(function ($zone) use ($searchTerm) {
            $filteredSlips = $zone->slips->filter(function ($slip) use ($searchTerm) {
                $hasBoats = $slip->boats->isNotEmpty();

                if ($this->statusFilter === 'en_marina' && !$hasBoats) {
                    return false;
                }
                if ($this->statusFilter === 'free' && $hasBoats) {
                    return false;
                }
                if ($this->statusFilter === 'de_viaje') {
                    return false; // Cuando filtra por 'En Zarpe', mostramos el panel de embarcaciones por fuera
                }

                if ($searchTerm !== '') {
                    $codeMatch = str_contains(mb_strtolower($slip->code), $searchTerm);
                    $boatMatch = $slip->boats->contains(function ($b) use ($searchTerm) {
                        return str_contains(mb_strtolower($b->name), $searchTerm)
                            || str_contains(mb_strtolower($b->matricula), $searchTerm)
                            || str_contains(mb_strtolower($b->owner_name), $searchTerm);
                    });
                    return $codeMatch || $boatMatch;
                }

                return true;
            });

            $zoneCopy = clone $zone;
            $zoneCopy->setRelation('slips', $filteredSlips);
            return $zoneCopy;
        })->filter(fn($z) => $z->slips->isNotEmpty());

        // Embarcaciones actualmente en zarpe (con puesto liberado)
        $sailingBoatsQuery = Boat::where('navigation_status', 'de_viaje')
            ->with(['activeSailing.originSlip.zone'])
            ->orderBy('name');

        if ($searchTerm !== '') {
            $sailingBoatsQuery->where(function ($q) use ($searchTerm) {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$searchTerm}%"])
                    ->orWhereRaw('LOWER(matricula) LIKE ?', ["%{$searchTerm}%"])
                    ->orWhereRaw('LOWER(owner_name) LIKE ?', ["%{$searchTerm}%"]);
            });
        }
        $sailingBoats = $sailingBoatsQuery->get();

        $selectedSlip = $this->selectedSlipId
            ? Slip::with(['zone', 'boats.activeSailing'])->find($this->selectedSlipId)
            : null;

        $assignableBoats = Boat::query()
            ->with('slip')
            ->when(trim($this->assignSearch) !== '', function ($q) {
                $term = '%' . trim($this->assignSearch) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)
                        ->orWhere('matricula', 'like', $term)
                        ->orWhere('owner_name', 'like', $term);
                });
            })
            ->orderBy('name')
            ->limit(25)
            ->get();

        $allSlips = Slip::with('zone')->orderBy('sort_order')->get();
        $pendingBoat = $this->pendingBoatId ? Boat::with('slip')->find($this->pendingBoatId) : null;
        $relocatingBoat = $this->relocatingBoatId ? Boat::find($this->relocatingBoatId) : null;
        $sailingBoat = $this->sailingBoatId ? Boat::find($this->sailingBoatId) : null;
        $returningBoat = $this->returningBoatId ? Boat::with('activeSailing')->find($this->returningBoatId) : null;

        return view('livewire.slips-board', compact(
            'filteredZones',
            'sailingBoats',
            'selectedSlip',
            'assignableBoats',
            'allSlips',
            'pendingBoat',
            'relocatingBoat',
            'sailingBoat',
            'returningBoat'
        ));
    }
}
