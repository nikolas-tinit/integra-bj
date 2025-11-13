<?php

// app/Console/Commands/SyncZoppyProducts.php
namespace App\Console\Commands;

use App\Models\ZoppyProductMap;
use App\Services\ZoppyClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncZoppyProducts extends Command
{
    protected $signature = 'zoppy:sync-products {--limit=0}';
    protected $description = 'Sincroniza produtos do ERP (Postgres) para Zoppy e persiste mapa no MySQL';

    public function handle(ZoppyClient $zoppy): int
    {
        $sql = file_get_contents(storage_path('sql/erp_products.sql'));
        $rows = DB::connection('erp')->select($sql);

        $limit = (int)$this->option('limit');
        $count = 0;

        foreach ($rows as $r) {
            $payload = json_decode($r->row_to_json ?? '[]', true);
            if (!is_array($payload) || empty($payload)) continue;

            $externalId = $payload['externalId'] ?? null;
            if (!$externalId) continue;

            $payloadHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $existing = ZoppyProductMap::where('external_id', $externalId)->first();

            if ($existing && $existing->last_payload_hash === $payloadHash && $existing->status === 'synced') {
                $this->line("SKIP -> product externalId={$externalId} (sem mudanças)");
                continue;
            }

            $resp    = $zoppy->createProduct($payload);
            $zoppyId = $resp['id'] ?? ($resp['productId'] ?? null);
            $respExt = $resp['externalId'] ?? $externalId;

            if ($zoppyId) {
                ZoppyProductMap::updateOrCreate(
                    ['external_id' => $respExt],
                    [
                        'zoppy_id'          => $zoppyId,
                        'last_payload'      => $payload,
                        'last_payload_hash' => $payloadHash,
                        'status'            => 'synced',
                        'error_message'     => null,
                    ]
                );
                $this->info("OK  -> productId={$zoppyId} externalId={$respExt}");
            } else {
                $body = $resp['_body'] ?? json_encode($resp, JSON_UNESCAPED_UNICODE);
                ZoppyProductMap::updateOrCreate(
                    ['external_id' => $externalId],
                    [
                        'zoppy_id'          => null,
                        'last_payload'      => $payload,
                        'last_payload_hash' => $payloadHash,
                        'status'            => 'error',
                        'error_message'     => mb_substr($body, 0, 65535),
                    ]
                );
                $this->error("ERR -> product externalId={$externalId} | body: ".mb_substr($body,0,300));
            }

            $count++;
            if ($limit > 0 && $count >= $limit) break;
            usleep(120000);
        }

        $this->info("Produtos: finalizado. Processados: {$count}");
        return self::SUCCESS;
    }
}
