<?php

// app/Services/ZoppyClient.php
namespace App\Services;

use Illuminate\Support\Facades\Http;

class ZoppyClient
{
    public function __construct(
        private string $base = '',
        private string $proxy = '',
        private string $za = '',
        private string $auth = '',
    ) {
        $this->base = $this->base ?: config('services.zoppy.base');
        $this->proxy = $this->proxy ?: config('services.zoppy.proxy');
        $this->za    = $this->za    ?: config('services.zoppy.za');
        $this->auth  = $this->auth  ?: config('services.zoppy.auth');
    }

    public function createCustomer(array $payload): array
    {
        $url = $this->proxy.'?base='.urlencode($this->base).'&path=customers&za='.urlencode($this->za);

        $resp = Http::acceptJson()
            ->withHeaders([
                'Authorization' => $this->auth,
                'Content-Type'  => 'application/json',
            ])
            ->timeout(30)
            ->post($url, $payload);

        if ($resp->successful()) {
            return $resp->json() ?? [];
        }

        // retorna corpo de erro para logging/armazenamento
        return [
            '_status' => $resp->status(),
            '_body'   => $resp->body(),
        ];
    }


    public function createProduct(array $payload): array
    {
        $url = $this->proxy.'?base='.urlencode($this->base).'&path=products&za='.urlencode($this->za);
        $resp = Http::acceptJson()->withHeaders([
            'Authorization' => $this->auth, 'Content-Type' => 'application/json',
        ])->timeout(30)->post($url, $payload);

        return $resp->successful() ? ($resp->json() ?? []) : ['_status'=>$resp->status(),'._body'=>$resp->body()];
    }

    public function createOrder(array $payload): array
    {
        $url = $this->proxy.'?base='.urlencode($this->base).'&path=orders&za='.urlencode($this->za);
        $resp = Http::acceptJson()->withHeaders([
            'Authorization' => $this->auth, 'Content-Type' => 'application/json',
        ])->timeout(30)->post($url, $payload);

        return $resp->successful() ? ($resp->json() ?? []) : ['_status'=>$resp->status(),'_body'=>$resp->body()];
    }


}

