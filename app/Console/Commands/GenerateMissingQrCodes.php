<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;

class GenerateMissingQrCodes extends Command
{
    protected $signature = 'qr:generate-missing';
    protected $description = 'Génère les QR Codes pour les boutiques qui n\'en ont pas';

    public function handle()
    {
        $shops = Company::whereNull('qr_code')->orWhere('qr_code', '')->get();

        if ($shops->isEmpty()) {
            $this->info('✅ Toutes les boutiques ont déjà un QR Code.');
            return 0;
        }

        $this->info("🔄 {$shops->count()} boutique(s) à traiter...");
        $success = 0;
        $errors = 0;

        foreach ($shops as $shop) {
            try {
                $shop->generateQrCode();
                $success++;
                $this->line(" ✅ #{$shop->id} ({$shop->name})");
            } catch (\Exception $e) {
                $errors++;
                $this->error(" ❌ #{$shop->id} : {$e->getMessage()}");
            }
        }

        $this->info("✅ {$success} QR Code(s) généré(s)");
        if ($errors > 0) {
            $this->warn("⚠️ {$errors} erreur(s)");
        }

        return 0;
    }
}
