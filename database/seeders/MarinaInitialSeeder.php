<?php

namespace Database\Seeders;

use App\Models\Boat;
use App\Models\BoatDocument;
use App\Models\Sailing;
use App\Models\Slip;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MarinaInitialSeeder extends Seeder
{
    public function run(): void
    {
        // =========================================================================
        // 1. PROTECCIÓN CONTRA REINICIOS EN RENDER (NO SOBRESCRIBIR OPERACIONES)
        // =========================================================================
        if (Zone::count() > 0 && Boat::withTrashed()->count() > 0) {
            // Restaurar estado 'de_viaje' y liberar puesto de cualquier zarpe activo
            $activeSailings = Sailing::whereNull('returned_at')->get();
            foreach ($activeSailings as $sailing) {
                $boat = Boat::find($sailing->boat_id);
                if ($boat) {
                    $oldSlip = $boat->slip;
                    $boat->update([
                        'navigation_status' => 'de_viaje',
                        'slip_id' => null,
                    ]);
                    $oldSlip?->syncStatus();
                }
            }
            return;
        }

        // =========================================================================
        // 2. MANTÉN AQUÍ TUS BLOQUES ACTUALES DE:
        //    - Usuario Administrador (User::updateOrCreate...)
        //    - Las 8 Zonas Cromáticas y los 105 Puestos (Zone / Slip)
        //    - El arreglo de tus 42 Embarcaciones (Boat::updateOrCreate...)
        // =========================================================================

        // =========================================================================
        // 3. DOCUMENTO INICIAL DE PRUEBA (SIN LA COLUMNA 'notes')
        // =========================================================================
        $aventura = Boat::where('name', 'AVENTURA')->first();
        if ($aventura) {
            BoatDocument::updateOrCreate(
                ['boat_id' => $aventura->id, 'document_type' => 'Certificado de Radio'],
                [
                    'document_number' => 'INEA/CAGSI/2025/13-A-412',
                    'issued_at' => now()->subYear()->addDays(14)->format('Y-m-d'),
                    'expires_at' => now()->addDays(14)->format('Y-m-d'),
                ]
            );
        }
    }
}
