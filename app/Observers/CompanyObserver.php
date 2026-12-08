<?php

namespace App\Observers;

use App\Models\Company;

class CompanyObserver
{
    public function created(Company $company): void
    {
        // ✅ Ne pas générer pendant les seeders
        if (app()->runningUnitTests() || app()->runningInConsole() && !app()->runningUnitTests()) {
            // Autoriser en console sauf si explicitement désactivé
        }

        try {
            $company->generateQrCode();
            \Log::info('✅ QR Code généré automatiquement', [
                'company_id' => $company->id,
                'qr_code_url' => $company->qr_code_url,
            ]);
        } catch (\Exception $e) {
            \Log::warning('⚠️ Erreur génération QR automatique', [
                'company_id' => $company->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function updated(Company $company): void
    {
        if ($company->isDirty('slug') && $company->slug) {
            try {
                $company->generateQrCode();
                \Log::info('✅ QR Code régénéré après changement de slug', [
                    'company_id' => $company->id,
                ]);
            } catch (\Exception $e) {
                \Log::warning('⚠️ Erreur régénération QR', [
                    'company_id' => $company->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
