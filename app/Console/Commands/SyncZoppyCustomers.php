<?php

// app/Console/Commands/SyncZoppyCustomers.php
namespace App\Console\Commands;

use App\Models\ZoppyCustomerMap;
use App\Services\ZoppyClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncZoppyCustomers extends Command
{
    protected $signature = 'zoppy:sync-customers {--limit=0 : Limita quantidade por execução}';
    protected $description = 'Sincroniza clientes do ERP (Postgres) para Zoppy e persiste mapa no MySQL';

    public function handle(ZoppyClient $zoppy): int
    {
        $sql = file_get_contents(storage_path('sql/erp_customers.sql'));
        $rows = DB::connection('erp')->select($sql);

        $limit = (int)$this->option('limit');
        $count = 0;

        foreach ($rows as $r) {
            // cada linha traz a string JSON como row_to_json
            $payload = json_decode($r->row_to_json ?? '[]', true);
            if (!is_array($payload) || empty($payload)) {
                continue;
            }

            $externalId = $payload['externalId'] ?? null;
            if (!$externalId) continue;

            // idempotência: hash do payload
            $payloadHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            // se já temos o mesmo hash (sem mudanças), pular
            $existing = ZoppyCustomerMap::where('external_id', $externalId)->first();
            if ($existing && $existing->last_payload_hash === $payloadHash && $existing->status === 'synced') {
                $this->line("SKIP -> externalId={$externalId} (sem mudanças)");
                continue;
            }

            // envia
            $resp = $zoppy->createCustomer($payload);

            $zoppyId  = $resp['id'] ?? ($resp['customerId'] ?? null);
            $respExt  = $resp['externalId'] ?? $externalId;

            if ($zoppyId) {
                ZoppyCustomerMap::updateOrCreate(
                    ['external_id' => $respExt],
                    [
                        'zoppy_id'          => $zoppyId,
                        'last_payload'      => $payload,
                        'last_payload_hash' => $payloadHash,
                        'status'            => 'synced',
                        'error_message'     => null,
                    ]
                );
                $this->info("OK  -> customerId={$zoppyId} externalId={$respExt}");
            } else {
                $body = isset($resp['_body']) ? $resp['_body'] : json_encode($resp, JSON_UNESCAPED_UNICODE);
                ZoppyCustomerMap::updateOrCreate(
                    ['external_id' => $externalId],
                    [
                        'zoppy_id'          => null,
                        'last_payload'      => $payload,
                        'last_payload_hash' => $payloadHash,
                        'status'            => 'error',
                        'error_message'     => mb_substr($body, 0, 65535),
                    ]
                );
                $this->error("ERR -> externalId={$externalId} | body: ".mb_substr($body,0,300));
            }

            $count++;
            if ($limit > 0 && $count >= $limit) {
                break;
            }

            // leve “rate limit” para não estourar proxy/API (ajuste se necessário)
            usleep(120000); // 120ms
        }

        $this->info("Finalizado. Processados: {$count}");
        return self::SUCCESS;
    }
}
