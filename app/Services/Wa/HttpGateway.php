<?php

namespace App\Services\Wa;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

class HttpGateway implements WhatsAppGateway, SendsMedia
{
    protected $config;
    protected $client;

    public function __construct(array $config, ClientInterface $client = null)
    {
        $this->config = $config;
        $this->client = $client ?: new Client(['timeout' => $config['timeout'], 'connect_timeout' => 5, 'http_errors' => false]);
    }

    public function send($phone, $body)
    {
        return $this->post([$this->config['target_field'] => $phone, $this->config['message_field'] => $body]);
    }

    public function sendMedia($phone, $caption, $mediaUrl)
    {
        $c = $this->config;
        $fields = [$c['target_field'] => $phone, $c['message_field'] => $caption, ($c['media_field'] ?? 'url') => $mediaUrl];
        if (!empty($c['media_filename_field'])) {
            $fields[$c['media_filename_field']] = 'qr-antrean.png';
        }

        return $this->post($fields);
    }

    protected function post(array $fields)
    {
        $c = $this->config;
        if (empty($c['url'])) {
            throw new GatewayException('WA_GATEWAY_URL belum diisi di .env.', false);
        }

        $headers = [];
        if (!empty($c['token']) && !empty($c['auth_header'])) {
            $headers[$c['auth_header']] = $c['auth_prefix'] . $c['token'];
        }
        $options = ['headers' => $headers, 'http_errors' => false];
        $options[$c['format'] === 'json' ? 'json' : 'form_params'] = $fields;

        try {
            $res = $this->client->request('POST', $c['url'], $options);
        } catch (ConnectException $e) {
            throw new GatewayException('Tidak bisa terhubung ke gateway: ' . $this->short($e->getMessage()), true);
        } catch (RequestException $e) {
            throw new GatewayException('Permintaan ke gateway gagal: ' . $this->short($e->getMessage()), true);
        }

        $status = $res->getStatusCode();
        $raw = (string) $res->getBody();
        $json = json_decode($raw, true);

        if ($status === 401 || $status === 403) {
            throw new GatewayException('Gateway menolak token (HTTP ' . $status . ').', false);
        }
        if ($status === 429 || $status >= 500) {
            throw new GatewayException('Gateway sibuk (HTTP ' . $status . ').', true);
        }
        if ($status < 200 || $status >= 300) {
            throw new GatewayException('Gateway menolak pesan (HTTP ' . $status . '): ' . $this->short($raw), false);
        }
        // Banyak gateway membalas 200 dengan {"status": false, "reason": "..."}.
        if (is_array($json) && array_key_exists('status', $json) && ($json['status'] === false || $json['status'] === 'false' || $json['status'] === 'error')) {
            $why = isset($json['reason']) ? $json['reason'] : (isset($json['message']) ? $json['message'] : $raw);
            throw new GatewayException('Gateway menolak pesan: ' . $this->short(is_scalar($why) ? (string) $why : $raw), false);
        }

        foreach (['id', 'message_id', 'messageId'] as $k) {
            if (is_array($json) && isset($json[$k]) && is_scalar($json[$k])) {
                return mb_substr((string) $json[$k], 0, 100);
            }
        }
        if (is_array($json) && isset($json['id']) && is_array($json['id']) && isset($json['id'][0])) {
            return mb_substr((string) $json['id'][0], 0, 100);
        }

        return null;
    }

    protected function short($text)
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $text)), 0, 200);
    }
}
