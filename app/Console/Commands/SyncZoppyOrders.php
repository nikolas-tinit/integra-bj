<?php

// app/Console/Commands/SyncZoppyOrders.php
namespace App\Console\Commands;

use App\Models\ZoppyOrderMap;
use App\Services\ZoppyClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncZoppyOrders extends Command
{
    protected $signature = 'zoppy:sync-orders {--limit=0}';
    protected $description = 'Sincroniza pedidos do ERP (Postgres) para Zoppy e persiste mapa no MySQL';

    public function handle(ZoppyClient $zoppy): int
    {
        $sql  = file_get_contents(storage_path('sql/erp_orders.sql'));
        $rows = DB::connection('erp')->select($sql);

        $limit = (int)$this->option('limit');
        $count = 0;

//[row_to_json] => {"items": [{"sku": "1437", "name": "SALA - MANFROI", "price": 0.00, "quantity": 1, "productExternalId": "1437"}], "taxes": 0.00, "total": 3000.00, "status": "processing", "discount": 0.00, "shipping": 0.00, "subtotal": 3000.00, "createdAt": "2020-02-14T13:33:56Z", "updatedAt": "2020-02-14T15:41:15Z", "externalId": "100", "customerExternalId": "204"}

        foreach ($rows as $r) {
            $row = json_decode($r->row_to_json ?? '[]', true);


$externalId  = $row['externalId'];                 // pedido
$customerExt = $row['customerExternalId'] ?? null;


if ($customerExt) {
    $zoppyId = DB::table('zoppy_customers_map')   // << nome da sua tabela de mapa
        ->where('external_id', $customerExt)
        ->value('zoppy_id');
}

if (empty($zoppyId)) {
    // Sem vínculo, não adianta enviar — o Zoppy exige customerId válido
    $this->error("SKIP -> order externalId={$externalId} | sem customer zoppy_id para external={$customerExt}");
    // Opcional: grave numa tabela de pendências
    // DB::table('zoppy_orders_pending_customers')->insert([...]);
    continue;
}



$payload = [
    'externalId'          => (string) $externalId,
    'customerId'          => (string) $zoppyId,           // << ESSENCIAL
    'status'              => (string) $row['status'],
    'total'               => (float)  ($row['total'] ?? 0),
    'subtotal'            => (float)  ($row['subtotal'] ?? 0),
    'discount'            => (float)  ($row['discount'] ?? 0),
    'shipping'            => (float)  ($row['shipping'] ?? 0),
    'taxes'               => (float)  ($row['taxes'] ?? 0),
    'items'               => $row['items'],                      // sua lista agregada
    'createdAt'           => (string) $row['createdAt'],
    'updatedAt'           => (string) $row['updatedAt'],
];


            if (!is_array($payload) || empty($payload)) continue;

            $externalId = $payload['externalId'] ?? null;
            if (!$externalId) continue;

            $payloadHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $existing = ZoppyOrderMap::where('external_id', $externalId)->first();

            if ($existing && $existing->last_payload_hash === $payloadHash && $existing->status === 'synced') {
                $this->line("SKIP -> order externalId={$externalId} (sem mudanças)");
                continue;
            }

            $resp    = $zoppy->createOrder($payload);
            $zoppyId = $resp['id'] ?? ($resp['orderId'] ?? null);
            $respExt = $resp['externalId'] ?? $externalId;

            if ($zoppyId) {
                ZoppyOrderMap::updateOrCreate(
                    ['external_id' => $respExt],
                    [
                        'zoppy_id'          => $zoppyId,
                        'last_payload'      => $payload,
                        'last_payload_hash' => $payloadHash,
                        'status'            => 'synced',
                        'error_message'     => null,
                    ]
                );
                $this->info("OK  -> orderId={$zoppyId} externalId={$respExt}");
            } else {
                $body = $resp['_body'] ?? json_encode($resp, JSON_UNESCAPED_UNICODE);
                ZoppyOrderMap::updateOrCreate(
                    ['external_id' => $externalId],
                    [
                        'zoppy_id'          => null,
                        'last_payload'      => $payload,
                        'last_payload_hash' => $payloadHash,
                        'status'            => 'error',
                        'error_message'     => mb_substr($body, 0, 65535),
                    ]
                );
                $this->error("ERR -> order externalId={$externalId} | body: ".mb_substr($body,0,300));
            }

            $count++;
            if ($limit > 0 && $count >= $limit) break;
            usleep(150000);
        }

        $this->info("Pedidos: finalizado. Processados: {$count}");
        return self::SUCCESS;
    }
}
