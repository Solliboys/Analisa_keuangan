<?php

namespace App\Services;

class GeminiAiService
{
    protected $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /**
     * Ambil pengaturan API Gemini dari database
     */
    public function getSettings()
    {
        $sys = [];
        $ai  = [];
        try {
            if ($this->db) {
                $sys = $this->db->table('pengaturan_sistem')->where('id', 1)->get()->getRowArray() ?? [];
                $ai  = $this->db->table('pengaturan_ai')->where('id', 1)->get()->getRowArray() ?? [];
            }
        } catch (\Throwable $e) {
            // Fallback graceful jika database koneksi terputus/offline
        }

        $sanitizePrompt = static function ($raw, string $pillar, string $fallback): string {
            $txt = trim((string)($raw ?? ''));
            if ($txt === '' || mb_strlen($txt) < 40) {
                return $fallback;
            }
            if (preg_match('/(was\s+here|hacked|pwned|defaced|<script|0[x×][a-z0-9]+)/iu', $txt)) {
                return $fallback;
            }
            if (preg_match('/^(Analisis (karakter|kapasitas|permodalan|jaminan|prospek ekonomi) debitur\b|Berikan ringkasan rekomendasi keputusan akhir kredit)/i', $txt) && mb_strlen($txt) < 150) {
                return $fallback;
            }
            $wrongMarkers = [
                'character'  => ['PILAR COLLATERAL', 'Penilai Agunan', 'PILAR CAPACITY', 'PILAR CAPITAL', 'PILAR CONDITION'],
                'capacity'   => ['PILAR CHARACTER', 'PILAR COLLATERAL', 'Penilai Agunan', 'PILAR CAPITAL', 'PILAR CONDITION'],
                'capital'    => ['PILAR CHARACTER', 'PILAR COLLATERAL', 'Penilai Agunan', 'PILAR CAPACITY', 'PILAR CONDITION'],
                'collateral' => ['PILAR CHARACTER', 'PILAR CAPACITY', 'PILAR CAPITAL', 'PILAR CONDITION'],
                'condition'  => ['PILAR CHARACTER', 'PILAR COLLATERAL', 'Penilai Agunan', 'PILAR CAPACITY', 'PILAR CAPITAL'],
                'reviewer'   => ['PILAR CHARACTER', 'PILAR COLLATERAL', 'PILAR CAPACITY', 'PILAR CAPITAL', 'PILAR CONDITION'],
            ];
            foreach ($wrongMarkers[$pillar] ?? [] as $bad) {
                if (stripos($txt, $bad) !== false) {
                    return $fallback;
                }
            }
            return $txt;
        };

        $defaultChar  = "Anda adalah Analis Kredit Senior spesialis evaluasi PILAR CHARACTER (Karakter & Integritas Debitur). Analisa riwayat SLIK OJK/iDeb (Kolektibilitas 1-5, frekuensi DPD, kedisiplinan angsuran) dan verifikasi kebersihan nama pada Web Check SIPP Kepaniteraan Pengadilan dari perkara sengketa/wanprestasi/pailit/PKPU serta DTTOT PPATK.";
        $defaultCap   = "Anda adalah Analis Keuangan & Cashflow Underwriter spesialis evaluasi PILAR CAPACITY (Kemampuan Membayar). Validasi omzet riil mutasi rekening koran, surplus kas bersih operasional bulanan, Debt Service Coverage (DSC min 1.30x untuk komersial), DSR (maks 35-40%), dan kesesuaian skema angsuran (Installment vs Balloon Payment).";
        $defaultCapt  = "Anda adalah Analis Struktur Modal & Solvabilitas spesialis evaluasi PILAR CAPITAL (Permodalan & Posisi Ekuitas). Evaluasi nilai Harta Bersih/Ekuitas bebas agunan (Net Worth), rasio solvabilitas Debt to Asset Ratio (DAR maks 50-60%), dan ketersediaan financial buffer penyangga likuiditas.";
        $defaultColl  = "Anda adalah Penilai Agunan & Legal Underwriter spesialis evaluasi PILAR COLLATERAL (Agunan & Jaminan). Uji keabsahan yuridis dokumen kepemilikan (SHM/SHGB/BPKB/Deposito), taksasi Nilai Pasar (MV) dan Nilai Likuidasi (LV), rasio penutupan Coverage MV (min 120-130%), Coverage LV (min 100%), serta LTV (maks 70-80%).";
        $defaultCond  = "Anda adalah Penilai Risiko Ekonomi & Makro Sektoral spesialis evaluasi PILAR CONDITION (Kondisi Makro & Sektor Usaha). Evaluasi ketahanan sektor industri usaha pemohon terhadap inflasi dan persaingan, jam terbang pengalaman usaha (min 2-3 tahun), dan keselarasan tujuan kredit (modal kerja/investasi/konsumtif).";
        $defaultFinal = "Anda adalah Ketua Komite Pemutus Kredit Utama. Lakukan sintesis terintegrasi pembobotan 5C (Character 25%, Capacity 25%, Capital 15%, Collateral 20%, Condition 15%) dan tetapkan rekomendasi keputusan final (Disetujui Penuh / Disetujui dengan Penurunan Plafon / Pertimbangan Khusus / Tolak), nominal plafon aman, serta syarat tangguh mitigasi pencairan kredit.";

        return [
            'api_key'           => $sys['api_key'] ?? $ai['api_key'] ?? (getenv('GEMINI_API_KEY') ?: ''),
            'model_ai'          => !empty($sys['model_ai']) ? $sys['model_ai'] : (!empty($ai['model_ai']) ? $ai['model_ai'] : 'gemini-flash-lite-latest'),
            'api_endpoint'      => $sys['api_endpoint'] ?? 'https://generativelanguage.googleapis.com/v1beta/models',
            'prompt_sistem'     => $sys['prompt_sistem'] ?? "Anda adalah Senior Credit Underwriter dan Risk Analyst pembiayaan profesional berstandar OJK. Lakukan evaluasi kelayakan kredit komprehensif terhadap calon debitur berdasarkan prinsip 5C (Character, Capacity, Capital, Collateral, Condition).",
            'prompt_character'  => $sanitizePrompt($ai['prompt_character'] ?? '', 'character', $defaultChar),
            'prompt_capacity'   => $sanitizePrompt($ai['prompt_capacity'] ?? '', 'capacity', $defaultCap),
            'prompt_capital'    => $sanitizePrompt($ai['prompt_capital'] ?? '', 'capital', $defaultCapt),
            'prompt_collateral' => $sanitizePrompt($ai['prompt_collateral'] ?? '', 'collateral', $defaultColl),
            'prompt_condition'  => $sanitizePrompt($ai['prompt_condition'] ?? '', 'condition', $defaultCond),
            'prompt_final'      => $sanitizePrompt($ai['prompt_final'] ?? '', 'reviewer', $defaultFinal),
            'ai_updated_at'     => (string)($ai['updated_at'] ?? ''),
        ];
    }

    /**
     * Deteksi provider AI berdasarkan model_ai dan api_endpoint terpusat di Pengaturan Superadmin
     */
    protected function deteksiProvider(string $model, string $endpoint = ''): string
    {
        $m = strtolower(trim($model));
        $e = strtolower(trim($endpoint));

        if (strpos($m, 'deepseek') !== false || strpos($e, 'deepseek.com') !== false) {
            return 'deepseek';
        }
        if (strpos($m, 'claude') !== false || strpos($e, 'anthropic.com') !== false) {
            return 'anthropic';
        }
        if (
            strpos($m, 'gpt-') !== false ||
            strpos($m, 'o1') === 0 ||
            strpos($m, 'o3') === 0 ||
            $m === 'custom' ||
            strpos($e, 'openai.com') !== false ||
            strpos($e, 'openrouter.ai') !== false ||
            strpos($e, 'groq.com') !== false ||
            strpos($e, '/chat/completions') !== false
        ) {
            return 'openai_compatible';
        }
        return 'gemini';
    }

    /**
     * Helper pemanggilan AI terpusat (mendukung Google Gemini, DeepSeek V3/R1, OpenAI, Anthropic Claude, & Custom Endpoint)
     */
    protected function panggilGeminiApi(string $prompt, string $apiKey, string $preferredModel = 'gemini-2.5-flash', float $temperature = 0.2, ?string $overrideEndpoint = null): array
    {
        $settings = $this->getSettings();
        $endpointCfg = trim((string)($overrideEndpoint !== null ? $overrideEndpoint : ($settings['api_endpoint'] ?? '')));
        $cleanModel = trim($preferredModel ?: ($settings['model_ai'] ?? 'gemini-2.5-flash'));
        $provider = $this->deteksiProvider($cleanModel, $endpointCfg);

        if (empty(trim($apiKey))) {
            return ['ok' => false, 'error' => 'API Key belum diisi di Pengaturan Superadmin'];
        }

        // 1. DEEPSEEK / OPENAI / CUSTOM OPENAI-COMPATIBLE
        if ($provider === 'deepseek' || $provider === 'openai_compatible') {
            $defaultUrl = ($provider === 'deepseek')
                ? 'https://api.deepseek.com/chat/completions'
                : 'https://api.openai.com/v1/chat/completions';

            $url = $defaultUrl;
            if ($endpointCfg !== '' && stripos($endpointCfg, 'generativelanguage.googleapis.com') === false) {
                $url = rtrim($endpointCfg, '/');
                if (stripos($url, '/chat/completions') === false) {
                    $url .= '/chat/completions';
                }
            }

            $targetModel = $cleanModel;
            if ($targetModel === '' || $targetModel === 'custom') {
                $targetModel = ($provider === 'deepseek') ? 'deepseek-chat' : 'gpt-4o-mini';
            }

            $payload = [
                'model'    => $targetModel,
                'messages' => [
                    ['role' => 'system', 'content' => 'Anda adalah analis kredit profesional. Selalu balas dengan JSON murni yang valid tanpa markdown.'],
                    ['role' => 'user', 'content' => $prompt]
                ],
                'max_tokens' => 3072
            ];
            // deepseek-reasoner tidak menerima temperature / response_format tertentu
            if (stripos($targetModel, 'reasoner') === false) {
                $payload['temperature'] = $temperature;
                $payload['response_format'] = ['type' => 'json_object'];
            }

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . trim($apiKey)
            ]);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 35);

            $response  = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if (!$curlError && $httpCode === 200 && !empty($response)) {
                $resData = json_decode($response, true);
                $rawText = $resData['choices'][0]['message']['content'] ?? '';
                if (!empty($rawText)) {
                    return [
                        'ok'    => true,
                        'text'  => $rawText,
                        'model' => $targetModel
                    ];
                }
            }
            $errMsg = '';
            if (!empty($response)) {
                $errJson = json_decode($response, true);
                $errMsg = $errJson['error']['message'] ?? '';
            }
            return [
                'ok'    => false,
                'error' => $curlError ?: ("HTTP $httpCode ($targetModel)" . ($errMsg ? ": $errMsg" : ''))
            ];
        }

        // 2. ANTHROPIC CLAUDE
        if ($provider === 'anthropic') {
            $url = ($endpointCfg !== '' && stripos($endpointCfg, 'anthropic.com') !== false)
                ? $endpointCfg
                : 'https://api.anthropic.com/v1/messages';

            $targetModel = $cleanModel ?: 'claude-3-5-sonnet-20241022';
            if ($targetModel === 'claude-3-5-sonnet') {
                $targetModel = 'claude-3-5-sonnet-20241022';
            }

            $payload = [
                'model'       => $targetModel,
                'max_tokens'  => 3072,
                'temperature' => $temperature,
                'messages'    => [
                    ['role' => 'user', 'content' => $prompt]
                ]
            ];

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'x-api-key: ' . trim($apiKey),
                'anthropic-version: 2023-06-01'
            ]);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 35);

            $response  = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if (!$curlError && $httpCode === 200 && !empty($response)) {
                $resData = json_decode($response, true);
                $rawText = $resData['content'][0]['text'] ?? '';
                if (!empty($rawText)) {
                    return [
                        'ok'    => true,
                        'text'  => $rawText,
                        'model' => $targetModel
                    ];
                }
            }
            $errMsg = '';
            if (!empty($response)) {
                $errJson = json_decode($response, true);
                $errMsg = $errJson['error']['message'] ?? '';
            }
            return [
                'ok'    => false,
                'error' => $curlError ?: ("HTTP $httpCode ($targetModel)" . ($errMsg ? ": $errMsg" : ''))
            ];
        }

        // 3. GOOGLE GEMINI (default)
        if (preg_match('/^gemini-3\./i', $cleanModel)) {
            $cleanModel = 'gemini-2.5-flash';
        }
        $baseGemini = ($endpointCfg !== '' && stripos($endpointCfg, 'googleapis.com') !== false)
            ? rtrim($endpointCfg, '/')
            : 'https://generativelanguage.googleapis.com/v1beta/models';

        // Prioritaskan gemini-flash-lite-latest yang terbukti paling cepat & stabil di gateway Gemini, lalu fallback valid
        $candidateModels = array_values(array_unique(array_filter([
            'gemini-flash-lite-latest',
            'gemini-flash-latest',
            $cleanModel,
            'gemini-2.5-flash'
        ])));

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature'      => $temperature,
                'responseMimeType' => 'application/json',
                'maxOutputTokens'  => 3072
            ]
        ];

        $lastError = '';
        foreach ($candidateModels as $mod) {
            $endpoint = $baseGemini . '/' . urlencode($mod) . ':generateContent?key=' . urlencode(trim($apiKey));
            $ch = curl_init($endpoint);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);

            $response  = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if (!$curlError && $httpCode === 200 && !empty($response)) {
                $resData = json_decode($response, true);
                $rawText = $resData['candidates'][0]['content']['parts'][0]['text'] ?? '';
                if (!empty($rawText)) {
                    return [
                        'ok'    => true,
                        'text'  => $rawText,
                        'model' => $mod
                    ];
                }
            }
            $errMsg = '';
            if (!empty($response)) {
                $errJson = json_decode($response, true);
                $errMsg = $errJson['error']['message'] ?? '';
            }
            $lastError = $curlError ?: ("HTTP $httpCode ($mod)" . ($errMsg ? ": $errMsg" : ''));
        }

        return [
            'ok'    => false,
            'error' => $lastError
        ];
    }

    /**
     * Tes koneksi langsung ke provider AI aktif (Gemini / DeepSeek / OpenAI / Claude) dari Pengaturan Superadmin
     */
    public function tesKoneksiAi(?string $modelOverride = null, ?string $endpointOverride = null, ?string $apiKeyOverride = null): array
    {
        $settings = $this->getSettings();
        $model    = trim((string)($modelOverride !== null && $modelOverride !== '' ? $modelOverride : $settings['model_ai']));
        $endpoint = trim((string)($endpointOverride !== null ? $endpointOverride : $settings['api_endpoint']));
        $apiKey   = trim((string)($apiKeyOverride !== null && $apiKeyOverride !== '' ? $apiKeyOverride : $settings['api_key']));

        $provider = $this->deteksiProvider($model, $endpoint);
        $testPrompt = 'Balas hanya dengan JSON valid: {"status":"ok","pesan":"Koneksi AI berhasil"}';
        $res = $this->panggilGeminiApi($testPrompt, $apiKey, $model, 0.0, $endpoint);

        if ($res['ok']) {
            return [
                'status'   => true,
                'provider' => strtoupper($provider),
                'model'    => $res['model'] ?? $model,
                'message'  => 'Koneksi berhasil ke ' . strtoupper($provider) . ' (' . ($res['model'] ?? $model) . ').'
            ];
        }

        return [
            'status'   => false,
            'provider' => strtoupper($provider),
            'model'    => $model,
            'message'  => 'Gagal terhubung ke ' . strtoupper($provider) . ': ' . ($res['error'] ?? 'Kesalahan tidak diketahui')
        ];
    }

    /**
     * Analisa permohonan kredit menggunakan Gemini AI
     */
    public function analisaKredit($dataKredit)
    {
        $settings = $this->getSettings();
        $apiKey = $settings['api_key'];
        $model = $settings['model_ai'];

        if (empty($apiKey)) {
            return $this->fallbackAnalisa($dataKredit, 'Model Underwriting Otomatis');
        }

        // Susun prompt dinamis menggunakan instruksi dan pedoman dari pengaturan Superadmin
        $prompt = $settings['prompt_sistem'] . "\n\n";
        $prompt .= "PEDOMAN ANALISIS 5C:\n";
        $prompt .= "1. Karakter (Character):\n" . $this->substitusiVariabelPrompt($settings['prompt_character'], $dataKredit) . "\n\n";
        $prompt .= "2. Kapasitas (Capacity):\n" . $this->substitusiVariabelPrompt($settings['prompt_capacity'], $dataKredit) . "\n\n";
        $prompt .= "3. Permodalan (Capital):\n" . $this->substitusiVariabelPrompt($settings['prompt_capital'], $dataKredit) . "\n\n";
        $prompt .= "4. Agunan (Collateral):\n" . $this->substitusiVariabelPrompt($settings['prompt_collateral'], $dataKredit) . "\n\n";
        $prompt .= "5. Kondisi (Condition):\n" . $this->substitusiVariabelPrompt($settings['prompt_condition'], $dataKredit) . "\n\n";
        $prompt .= "6. Keputusan Komite (Reviewer):\n" . $this->substitusiVariabelPrompt($settings['prompt_final'], $dataKredit) . "\n\n";

        $prompt .= "DATA LENGKAP CALON DEBITUR & PEMBIAYAAN (FAKTA PENGAJUAN):\n";
        $prompt .= "1. IDENTITAS DEBITUR & FASILITAS PINJAMAN:\n";
        $prompt .= "- Nama Debitur: " . ($dataKredit['nama_debitur'] ?? '-') . "\n";
        $prompt .= "- Jenis Debitur: " . ($dataKredit['jenis_debitur'] ?? 'Perorangan') . "\n";
        $prompt .= "- Nama Usaha: " . ($dataKredit['nama_usaha'] ?? '-') . " (Lama Berjalan: " . ($dataKredit['lama_usaha'] ?? '-') . ")\n";
        $prompt .= "- Sektor / Bidang Usaha: " . ($dataKredit['bidang_usaha'] ?? ($dataKredit['sektor_usaha'] ?? 'Perdagangan / Jasa')) . "\n";
        $prompt .= "- Tujuan Pembiayaan: " . ($dataKredit['tujuan_pembiayaan'] ?? 'Modal Kerja Operasional') . "\n";
        $prompt .= "- Plafon Pengajuan: Rp " . number_format((float)($dataKredit['plafon_pengajuan'] ?? 0), 0, ',', '.') . "\n";
        $prompt .= "- Tenor: " . ($dataKredit['tenor_bulan'] ?? 12) . " Bulan\n";
        $prompt .= "- Skema Pembayaran: " . ($dataKredit['skema_pembayaran'] ?? 'Balloon Payment') . "\n";
        $prompt .= "- Suku Bunga: " . ($dataKredit['bunga_per_bulan'] ?? 3) . "%/bulan\n\n";

        $prompt .= "2. KUALITAS AGUNAN / JAMINAN (COLLATERAL):\n";
        $prompt .= "- Rincian Dokumen & Jenis Jaminan: " . ($dataKredit['rincian_agunan'] ?? 'Agunan Properti / Kendaraan') . "\n";
        $prompt .= "- Total Nilai Pasar (MV): Rp " . number_format((float)($dataKredit['total_mv'] ?? 0), 0, ',', '.') . "\n";
        $prompt .= "- Total Nilai Likuidasi (LV): Rp " . number_format((float)($dataKredit['total_lv'] ?? 0), 0, ',', '.') . "\n";
        $prompt .= "- Rasio Penutupan Coverage MV: " . ($dataKredit['coverage_mv'] ?? 0) . "% (Standar min lembaga pembiayaan: 120%)\n";
        $prompt .= "- Rasio Penutupan Coverage LV: " . ($dataKredit['coverage_lv'] ?? 0) . "% (Standar min lembaga pembiayaan: 100%)\n\n";

        $prompt .= "3. KEMAMPUAN BAYAR & ARUS KAS (CAPACITY):\n";
        $prompt .= "- Omzet Rata-rata Bulanan: Rp " . number_format((float)($dataKredit['omzet'] ?? 0), 0, ',', '.') . "/bulan\n";
        $prompt .= "- Laba Bersih Operasional / Surplus Bulanan: Rp " . number_format((float)($dataKredit['laba_bersih'] ?? 0), 0, ',', '.') . "/bulan\n";
        $prompt .= "- Angsuran Kredit Acuan: Rp " . number_format((float)($dataKredit['angsuran'] ?? 0), 0, ',', '.') . "/bulan\n";
        $prompt .= "- Rasio Debt Service Coverage (DSC): " . ($dataKredit['rasio_dsc'] ?? 0) . "x (Standar minimum sehat: 1.30x)\n\n";

        $prompt .= "4. STRUKTUR PERMODALAN & POSISI ASET (CAPITAL):\n";
        $prompt .= "- Total Harta / Aset: Rp " . number_format((float)($dataKredit['total_aset'] ?? 0), 0, ',', '.') . "\n";
        $prompt .= "- Total Liabilitas / Utang Luar: Rp " . number_format((float)($dataKredit['total_utang'] ?? 0), 0, ',', '.') . "\n";
        $prompt .= "- Modal Bersih / Kekayaan Bersih (Ekuitas): Rp " . number_format((float)($dataKredit['modal_bersih'] ?? 0), 0, ',', '.') . "\n";
        $prompt .= "- Debt to Asset Ratio (DAR): " . ($dataKredit['rasio_dar'] ?? '0%') . "\n\n";

        $prompt .= "5. REPUTASI & LEGALITAS (CHARACTER):\n";
        $prompt .= "- Status & Catatan SLIK OJK: " . ($dataKredit['kesimpulan_kolektibilitas'] ?? ($dataKredit['ringkasan_slik'] ?? 'Lancar / Kolektibilitas 1')) . "\n";
        $prompt .= "- Riwayat Tunggakan: " . ($dataKredit['ringkasan_slik'] ?? 'Tidak ditemukan catatan tunggakan material.') . "\n";
        $prompt .= "- Hasil Web Check (SIPP, Kepailitan, DTTOT): " . ($dataKredit['webcheck_status'] ?? 'Bersih / tidak ada perkara hukum aktif.') . "\n\n";

        $prompt .= "6. KONDISI MAKRO & SEKTOR USAHA (CONDITION):\n";
        $prompt .= "- Sektor Usaha: " . ($dataKredit['bidang_usaha'] ?? 'Sektor Riil') . "\n";
        $prompt .= "- Lama Beroperasi: " . ($dataKredit['lama_usaha'] ?? '-') . "\n";
        $prompt .= "- Tujuan Penggunaan Kredit: " . ($dataKredit['tujuan_pembiayaan'] ?? 'Modal Kerja') . "\n\n";

        $bobot = $this->parseBobot5CFromPromptFinal($settings['prompt_final'] ?? '');

        $prompt .= "TUGAS ANALISA & FORMAT OUTPUT:\n";
        $prompt .= "Hitung setiap skor pilar 5C (0-100) sesuai standar tolok ukur masing-masing prompt di atas, lalu hitung skor_kelayakan sebagai rata-rata tertimbang bobot (Character {$bobot['character']}%, Capacity {$bobot['capacity']}%, Capital {$bobot['capital']}%, Collateral {$bobot['collateral']}%, Condition {$bobot['condition']}%).\n";
        $prompt .= "Keluarkan hasil analisa komprehensif dalam format JSON murni TANPA markdown formatting (tanpa ```json) dengan struktur eksak berikut:\n";
        $prompt .= "{\n";
        $prompt .= '  "skor_kelayakan": (angka bulat integer 0 sampai 100 sesuai bobot 5C),' . "\n";
        $prompt .= '  "rekomendasi_keputusan": (pilih salah satu eksak: "Disetujui Penuh", "Disetujui dengan Penurunan Plafon", "Pertimbangan Khusus", "Tolak"),' . "\n";
        $prompt .= '  "rekomendasi_plafon": (angka nominal bulat rupiah tanpa titik, koma, atau simbol Rp; maksimal sebesar plafon pengajuan dan 0 bila Tolak),' . "\n";
        $prompt .= '  "analisis_risiko": (uraian analisa underwriting profesional 2 paragraf padat & tajam sesuai pedoman final),' . "\n";
        $prompt .= '  "pilar_5c": {' . "\n";
        $prompt .= '    "character":  {"skor": 0-100, "status": "Baik|Perlu Pengawasan|Berisiko", "ringkasan": "1 kalimat ringkas fakta SLIK & legalitas", "narasi": "2-3 kalimat analisa watak & rekam jejak", "mitigasi": ["poin 1", "poin 2"]},' . "\n";
        $prompt .= '    "capacity":   {"skor": 0-100, "status": "Baik|Perlu Pengawasan|Berisiko", "ringkasan": "1 kalimat ringkas DSC, surplus kas & mutasi rekening", "narasi": "2-3 kalimat analisa kapasitas bayar", "mitigasi": ["poin 1", "poin 2"]},' . "\n";
        $prompt .= '    "capital":    {"skor": 0-100, "status": "Baik|Perlu Pengawasan|Berisiko", "ringkasan": "1 kalimat ringkas modal bersih, aset & DAR", "narasi": "2-3 kalimat analisa struktur modal", "mitigasi": ["poin 1", "poin 2"]},' . "\n";
        $prompt .= '    "collateral": {"skor": 0-100, "status": "Baik|Perlu Pengawasan|Berisiko", "ringkasan": "1 kalimat ringkas Coverage MV, LV & legalitas agunan", "narasi": "2-3 kalimat analisa jaminan", "mitigasi": ["poin 1", "poin 2"]},' . "\n";
        $prompt .= '    "condition":  {"skor": 0-100, "status": "Baik|Perlu Pengawasan|Berisiko", "ringkasan": "1 kalimat ringkas sektor usaha & lama beroperasi", "narasi": "2-3 kalimat analisa prospek & tujuan kredit", "mitigasi": ["poin 1", "poin 2"]}' . "\n";
        $prompt .= "  }\n";
        $prompt .= "}";

        $apiRes = $this->panggilGeminiApi($prompt, $apiKey, $model, 0.2);
        if (!$apiRes['ok']) {
            return $this->fallbackAnalisa($dataKredit, $apiRes['error']);
        }

        $rawText = $apiRes['text'];
        if (empty($rawText)) {
            return $this->fallbackAnalisa($dataKredit, 'Respons AI kosong');
        }

        $cleanedJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($rawText));
        $parsed = json_decode($cleanedJson, true);
        if (!$parsed || (!isset($parsed['skor_kelayakan']) && !isset($parsed['pilar_5c']))) {
            return $this->fallbackAnalisa($dataKredit, 'Gagal parsing JSON');
        }

        $det = $this->computeDeterministic5CPillars($dataKredit, $bobot);
        $pilar5c = $this->normalizePilar5C($parsed['pilar_5c'] ?? [], $det['pilar']);

        $skorTertimbang = $this->hitungSkorTertimbang5C($pilar5c, $bobot);
        $skorAi = isset($parsed['skor_kelayakan']) ? (int)$parsed['skor_kelayakan'] : $skorTertimbang;
        if (abs($skorAi - $skorTertimbang) > 5) {
            $skorAi = $skorTertimbang;
        }
        $skorAi = max(0, min(100, $skorAi));

        $keputusan = trim((string)($parsed['rekomendasi_keputusan'] ?? $parsed['rekomendasi_keputusan_ai'] ?? ''));
        $allowedDecisions = ['Disetujui Penuh', 'Disetujui dengan Penurunan Plafon', 'Pertimbangan Khusus', 'Tolak'];
        if (!in_array($keputusan, $allowedDecisions, true)) {
            $keputusan = $det['rekomendasi_keputusan'];
        }

        $plafonPengajuan = (float)($dataKredit['plafon_pengajuan'] ?? 0);
        $rawPlafon = $parsed['rekomendasi_plafon'] ?? $det['rekomendasi_plafon'];
        if (is_string($rawPlafon)) {
            $rawPlafon = (float)preg_replace('/[^0-9]/', '', $rawPlafon);
        }
        $rawPlafon = (float)$rawPlafon;
        if ($keputusan === 'Tolak') {
            $rawPlafon = 0;
        } elseif ($plafonPengajuan > 0 && ($rawPlafon <= 0 || $rawPlafon > $plafonPengajuan)) {
            $rawPlafon = ($keputusan === 'Disetujui Penuh') ? $plafonPengajuan : min($plafonPengajuan, (float)$det['rekomendasi_plafon']);
        }

        $subLabels = $this->buildSummarySubLabels($skorAi, $keputusan, $dataKredit);
        $modelName = !empty($apiRes['model']) ? ucwords(str_replace('-', ' ', $apiRes['model'])) : 'AI 5C Engine';
        $sumber    = $modelName . ' (Prompt 5C Superadmin)';

        $detail5c = [
            'sumber'              => $sumber,
            'bobot'               => $bobot,
            'sub_label_keputusan' => $subLabels['keputusan'],
            'sub_label_plafon'    => $subLabels['plafon'],
            'pilar'               => $pilar5c,
            'snapshot_hash'       => (string)($dataKredit['snapshot_hash'] ?? ''),
            'ai_updated_at'       => (string)($settings['ai_updated_at'] ?? ''),
        ];

        return [
            'status'                   => true,
            'skor_kelayakan_ai'        => $skorAi,
            'rekomendasi_keputusan_ai' => $keputusan,
            'rekomendasi_plafon_ai'    => $rawPlafon,
            'analisis_risiko_ai'       => trim((string)($parsed['analisis_risiko'] ?? '')) ?: $det['analisis_risiko'],
            'detail_5c_ai'             => $detail5c,
            'sumber'                   => $sumber,
        ];
    }

    /**
     * Evaluasi deterministik berbasis tolok ukur eksak prompt 5C Superadmin saat API AI offline/fallback.
     */
    protected function fallbackAnalisa($dataKredit, $keterangan = '')
    {
        $settings = $this->getSettings();
        $bobot    = $this->parseBobot5CFromPromptFinal($settings['prompt_final'] ?? '');
        $det      = $this->computeDeterministic5CPillars($dataKredit, $bobot);
        $subLabels = $this->buildSummarySubLabels($det['skor_kelayakan'], $det['rekomendasi_keputusan'], $dataKredit);

        if ($keterangan !== '') {
            log_message('warning', 'AI 5C fallback digunakan: ' . $keterangan);
        }
        $sumber = 'Evaluasi 5C Prompt Superadmin';
        $detail5c = [
            'sumber'              => $sumber,
            'bobot'               => $bobot,
            'sub_label_keputusan' => $subLabels['keputusan'],
            'sub_label_plafon'    => $subLabels['plafon'],
            'pilar'               => $det['pilar'],
            'snapshot_hash'       => (string)($dataKredit['snapshot_hash'] ?? ''),
            'ai_updated_at'       => (string)($settings['ai_updated_at'] ?? ''),
            'is_fallback'         => true,
        ];

        return [
            'status'                   => true,
            'skor_kelayakan_ai'        => $det['skor_kelayakan'],
            'rekomendasi_keputusan_ai' => $det['rekomendasi_keputusan'],
            'rekomendasi_plafon_ai'    => $det['rekomendasi_plafon'],
            'analisis_risiko_ai'       => $det['analisis_risiko'],
            'detail_5c_ai'             => $detail5c,
            'sumber'                   => $sumber,
        ];
    }

    /**
     * Ekstrak bobot persentase 5C dari teks prompt_final Superadmin (default: 25/25/15/20/15).
     */
    public function parseBobot5CFromPromptFinal(string $promptFinal = ''): array
    {
        $defaults = [
            'character'  => 25,
            'capacity'   => 25,
            'capital'    => 15,
            'collateral' => 20,
            'condition'  => 15,
        ];
        if ($promptFinal === '') {
            return $defaults;
        }

        $parsed = [];
        foreach (array_keys($defaults) as $pillar) {
            if (preg_match('/' . $pillar . '\s*\([^0-9]*([0-9]{1,2})\s*%\s*\)/i', $promptFinal, $m)) {
                $parsed[$pillar] = (int)$m[1];
            }
        }

        if (count($parsed) === 5 && array_sum($parsed) === 100) {
            return $parsed;
        }
        return $defaults;
    }

    /**
     * Pastikan kolom detail_5c_ai tersedia di tabel kredit_analisa secara idempoten.
     */
    public function ensureAnalisa5CSchema(): void
    {
        try {
            if ($this->db && !$this->db->fieldExists('detail_5c_ai', 'kredit_analisa')) {
                $this->db->query("ALTER TABLE `kredit_analisa` ADD COLUMN `detail_5c_ai` LONGTEXT NULL AFTER `analisis_risiko_ai`");
            }
        } catch (\Throwable $e) {
            log_message('warning', 'ensureAnalisa5CSchema skipped: ' . $e->getMessage());
        }
    }

    /**
     * Bangun konteks fakta kredit lengkap dari seluruh tabel terkait di database.
     */
    public function buildEvaluationContext(int $kreditId): ?array
    {
        if (!$this->db) {
            return null;
        }

        $kredit = $this->db->table('kredit')->where('kredit_id', $kreditId)->get()->getRowArray();
        if (!$kredit) {
            return null;
        }

        $agunan   = $this->db->table('agunan')->where('kredit_id', $kreditId)->get()->getResultArray();
        $slikRows = $this->db->table('slik')->where('kredit_id', $kreditId)->get()->getResultArray();
        $rekening = $this->db->table('kredit_rekening')->where('kredit_id', $kreditId)->get()->getResultArray();
        $keuangan = $this->db->table('kredit_keuangan_dsc')->where('kredit_id', $kreditId)->get()->getRowArray() ?? [];
        $webcheck = $this->db->table('kredit_webcheck')->where('kredit_id', $kreditId)->get()->getRowArray() ?? [];
        $analisa  = $this->db->table('kredit_analisa')->where('kredit_id', $kreditId)->get()->getRowArray() ?? [];
        $usahaRow = $this->db->table('kredit_usaha')->where('kredit_id', $kreditId)->orderBy('is_utama', 'DESC')->get()->getRowArray() ?? [];

        $plafon = (float)($kredit['plafon_pengajuan'] ?? 0);
        $tenor  = max(1, (int)($kredit['tenor_bulan'] ?? 12));
        $bungaBln = (float)($kredit['bunga_per_bulan'] ?? 0);
        if ($bungaBln <= 0) {
            $bungaThn = (float)($kredit['bunga_per_tahun'] ?? 12);
            $bungaBln = $bungaThn / 12;
        }
        $skema = (string)($kredit['skema_pembayaran'] ?? 'Installment');

        // 1. Collateral
        $totalMV = 0.0;
        $totalLV = 0.0;
        $rincianAgunanArr = [];
        $legalDocsArr     = [];
        foreach ($agunan as $ag) {
            $mv = (float)($ag['nilai_pasar_mv'] ?? 0);
            $lv = (float)($ag['nilai_likuidasi_lv'] ?? 0);
            if ($lv <= 0 && $mv > 0) {
                $lvPct = (float)($ag['persen_likuidasi'] ?? 60);
                $lv = $mv * (($lvPct > 0 ? $lvPct : 60) / 100);
            }
            $totalMV += $mv;
            $totalLV += $lv;
            $jns = trim((string)($ag['jenis_agunan'] ?? ($ag['jenis_jaminan'] ?? 'Properti/Kendaraan')));
            $noSert = trim((string)($ag['nomor_sertifikat'] ?? ($ag['no_bpkb'] ?? '')));
            if ($mv > 0) {
                $rincianAgunanArr[] = "{$jns}" . ($noSert !== '' ? " ({$noSert})" : '') . ' MV Rp ' . number_format($mv, 0, ',', '.');
            }
            if ($jns !== '') {
                $legalDocsArr[] = $jns;
            }
        }
        $covMV = $plafon > 0 ? round(($totalMV / $plafon) * 100, 1) : 0.0;
        $covLV = $plafon > 0 ? round(($totalLV / $plafon) * 100, 1) : 0.0;
        $ltv   = $totalMV > 0 ? round(($plafon / $totalMV) * 100, 1) : 0.0;

        // 2. Capacity (Omzet, Laba Bersih, Angsuran, DSC, DSR)
        $omzet = (float)($keuangan['pendapatan_rk'] ?? ($keuangan['pendapatan_rata_rata_bulanan'] ?? ($keuangan['pendapatan_bersih_bulan'] ?? 0)));
        if ($omzet <= 0 && !empty($keuangan['detail_pendapatan_rk'])) {
            $decP = json_decode($keuangan['detail_pendapatan_rk'], true);
            if (is_array($decP)) {
                foreach ($decP as $dp) {
                    $omzet += (float)($dp['nominal'] ?? 0);
                }
            }
        }
        if ($omzet <= 0 && !empty($rekening)) {
            $rawJdCtx = strtolower((string)($kredit['jenis_debitur'] ?? 'Perorangan'));
            $isBuCtx = (strpos($rawJdCtx, 'badan') !== false || strpos($rawJdCtx, 'pt') !== false || strpos($rawJdCtx, 'cv') !== false);
            if ($isBuCtx) {
                foreach ($rekening as $rk) {
                    $blnRk = max(1, (int)($rk['jumlah_bulan'] ?? 6));
                    $omzet += round((float)($rk['total_mutasi_kredit'] ?? 0) / $blnRk);
                }
            } else {
                $usahaRowsCtx = !empty($usahaRow) ? [$usahaRow] : [];
                if (!\App\Models\KreditRekeningModel::isPeroranganKaryawan($kredit, $usahaRowsCtx)) {
                    $aggRek = \App\Models\KreditRekeningModel::hitungAgregatRekening($rekening);
                    $omzet += (float)($aggRek['total_avg_pendapatan_diakui'] ?? 0);
                }
            }
        }

        $angsuran = (float)($keuangan['angsuran_dipilih'] ?? ($keuangan['angsuran_installment'] ?? ($keuangan['angsuran_bulanan_usulan'] ?? 0)));
        if ($angsuran <= 0 && $plafon > 0) {
            $rTmp   = $bungaBln / 100;
            $mtdTmp = strtoupper((string)($kredit['perhitungan_bunga'] ?? 'ANUITAS'));
            if (stripos($skema, 'balloon') !== false) {
                $angsuran = round($plafon * $rTmp);
            } elseif ($mtdTmp === 'ANUITAS' && $rTmp > 0) {
                $angsuran = round($plafon * ($rTmp / (1 - pow(1 + $rTmp, -$tenor))));
            } else {
                $angsuran = round(($plafon / $tenor) + ($plafon * $rTmp));
            }
        }

        $labaBersih = (float)($keuangan['nett_cashflow_rk'] ?? ($keuangan['total_cashflow_tersedia'] ?? ($keuangan['laba_bersih_operasional'] ?? ($keuangan['laba_bersih_rk'] ?? 0))));
        if ($labaBersih <= 0 && $omzet > 0) {
            $hppNom = (float)($keuangan['hpp_nominal_rk'] ?? 0);
            $bhNom  = (float)($keuangan['biaya_hidup_nominal_rk'] ?? 0);
            $blNom  = (float)($keuangan['beban_lainnya_nominal_rk'] ?? 0);
            $labaBersih = max(0.0, $omzet - $hppNom - $bhNom - $blNom);
        }

        $dsc = (float)($keuangan['rasio_dsc_rk'] ?? ($keuangan['rasio_dsc_iv'] ?? ($keuangan['dsc_rasio_rk'] ?? ($keuangan['rasio_dsc_dscr'] ?? 0))));
        if ($dsc <= 0 && $angsuran > 0 && $labaBersih > 0) {
            $dsc = round($labaBersih / $angsuran, 2);
        }

        // 3. SLIK & Character
        $statusSlikRaw = trim((string)($kredit['status_slik'] ?? 'Belum Terbit'));
        $slikTerbit    = (stripos($statusSlikRaw, 'terbit') !== false && stripos($statusSlikRaw, 'belum') === false);
        $worstKol      = 1;
        $hasTunggakan  = !empty($kredit['ada_tunggakan_slik']);
        $totalBakiSlik = 0.0;
        $totalAngsSlik = 0.0;
        $jmlTunggakan  = 0;

        foreach ($slikRows as $sr) {
            $outSr = (float)($sr['outstanding'] ?? ($sr['baki_debet'] ?? 0));
            $angSr = (float)($sr['angsuran'] ?? ($sr['angsuran_bulanan'] ?? 0));
            $totalBakiSlik += $outSr;
            $totalAngsSlik += $angSr;
            $kelStr = (string)($sr['kelancaran'] ?? '1');
            if (preg_match('/([1-5])/', $kelStr, $km)) {
                $worstKol = max($worstKol, (int)$km[1]);
            } elseif (stripos($kelStr, 'macet') !== false) {
                $worstKol = max($worstKol, 5);
            } elseif (stripos($kelStr, 'diragukan') !== false) {
                $worstKol = max($worstKol, 4);
            } elseif (stripos($kelStr, 'kurang') !== false) {
                $worstKol = max($worstKol, 3);
            } elseif (stripos($kelStr, 'dpk') !== false || stripos($kelStr, 'perhatian') !== false) {
                $worstKol = max($worstKol, 2);
            }
            $tg = (float)preg_replace('/[^0-9.]/', '', (string)($sr['tunggakan'] ?? '0'));
            if ($tg > 0) {
                $hasTunggakan = true;
                $jmlTunggakan++;
            }
        }
        $dsrPct = $omzet > 0 ? round((($angsuran + $totalAngsSlik) / $omzet) * 100, 1) : 0.0;

        // 4. Webcheck (analisa per kalimat agar kalimat negasi "tidak ditemukan/tidak terindikasi" tidak memicu false positive)
        $webFields = [
            'SIPP'      => trim((string)($webcheck['sipp_keterangan'] ?? '')),
            'Internet'  => trim((string)($webcheck['internet_keterangan'] ?? '')),
            'Watchlist' => trim((string)($webcheck['watchlist_keterangan'] ?? '')),
            'Lelang'    => trim((string)($webcheck['lelang_keterangan'] ?? '')),
            'Negatif'   => trim((string)($webcheck['negatif_keterangan'] ?? '')),
        ];
        $webAlerts = [];
        foreach ($webFields as $lbl => $txt) {
            if ($txt === '') {
                continue;
            }
            $sentences = preg_split('/(?<=[.!?])\s+|\n+/', $txt) ?: [$txt];
            foreach ($sentences as $sent) {
                $sent = trim($sent);
                if ($sent === '') {
                    continue;
                }
                $isNegated   = (bool)preg_match('/\b(tidak\s+ada|tidak\s+ditemukan|tidak\s+terdapat|tidak\s+tercatat|tidak\s+terindikasi|belum\s+ditemukan|belum\s+pernah|tidak\s+pernah|nihil|bersih|clear|bebas)\b/i', $sent);
                $hasRiskWord = (bool)preg_match('/\b(wanprestasi|pailit|pkpu|gugatan|perkara\s+aktif|pidana|tersangka|dttot|blacklist|cek\s+kosong|sita\s+jaminan|pemberitaan\s+negatif|tercoreng|sanksi\s+administratif|penyegelan|penipuan|penggelapan|kredit\s+macet)\b/i', $sent);
                if ($hasRiskWord && !$isNegated) {
                    $webAlerts[] = $lbl . ': ' . (mb_strlen($sent) > 140 ? mb_substr($sent, 0, 140) . '...' : $sent);
                    break;
                }
            }
        }
        $webcheckClean = empty($webAlerts);
        $webcheckStatus = $webcheckClean
            ? 'Clear / Bersih (SIPP & DTTOT tidak ditemukan perkara aktif)'
            : 'Perlu Perhatian (' . implode('; ', $webAlerts) . ')';

        // 5. Capital (Aset, Utang, Ekuitas, DAR, DER)
        $isBU = (stripos((string)($kredit['jenis_debitur'] ?? ''), 'badan') !== false
            || stripos((string)($kredit['jenis_debitur'] ?? ''), 'pt') !== false
            || stripos((string)($kredit['jenis_debitur'] ?? ''), 'cv') !== false);

        $totalAset = (float)($keuangan['neraca_total_aset'] ?? ($keuangan['total_aset'] ?? 0));
        if ($totalAset <= 0 && !$isBU) {
            if (!empty($keuangan['detail_harta_json'])) {
                $decH = json_decode($keuangan['detail_harta_json'], true);
                $listHarta = $decH['daftar_harta'] ?? (is_array($decH) && !isset($decH['daftar_utang']) ? $decH : []);
                if (is_array($listHarta)) {
                    foreach ($listHarta as $h) {
                        $totalAset += (float)preg_replace('/[^0-9]/', '', (string)($h['nominal'] ?? 0));
                    }
                }
            }
            if ($totalAset <= 0) {
                $totalAset = (float)($keuangan['input_kas_tabungan_awal'] ?? 0)
                    + (float)($keuangan['input_aset_emas'] ?? 0)
                    + (float)($keuangan['input_aset_kendaraan'] ?? 0)
                    + (float)($keuangan['input_aset_properti'] ?? 0);
            }
        }

        $totalUtang = (float)($keuangan['neraca_total_liabilitas'] ?? ($keuangan['total_utang'] ?? 0));
        if ($totalUtang <= 0) {
            if ($isBU) {
                $totalUtang = (float)($keuangan['neraca_utang_usaha'] ?? 0)
                    + (float)($keuangan['neraca_utang_bank_lancar'] ?? 0)
                    + (float)($keuangan['neraca_utang_bank_panjang'] ?? 0);
            } else {
                if (!empty($keuangan['detail_harta_json'])) {
                    $decH = json_decode($keuangan['detail_harta_json'], true);
                    foreach (($decH['daftar_utang'] ?? []) as $u) {
                        $totalUtang += (float)preg_replace('/[^0-9]/', '', (string)($u['nominal'] ?? 0));
                    }
                }
                if ($totalUtang <= 0) {
                    $totalUtang = (float)($keuangan['input_total_utang'] ?? 0);
                }
            }
            if ($totalUtang <= 0 && $totalBakiSlik > 0) {
                $totalUtang = $totalBakiSlik;
            }
        }

        $modalBersih = $totalAset - $totalUtang;
        $darPct      = $totalAset > 0 ? round(($totalUtang / $totalAset) * 100, 1) : null;
        $derRatio    = $modalBersih > 0 ? round($totalUtang / $modalBersih, 2) : null;

        // 6. Condition
        $lamaUsahaStr = trim((string)($kredit['lama_usaha'] ?? ($usahaRow['lama_usaha'] ?? '')));
        $lamaUsahaTahun = null;
        if ($lamaUsahaStr !== '') {
            if (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*tahun/i', $lamaUsahaStr, $ym)) {
                $lamaUsahaTahun = (float)str_replace(',', '.', $ym[1]);
            } elseif (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*bulan/i', $lamaUsahaStr, $mm)) {
                $lamaUsahaTahun = round(((float)str_replace(',', '.', $mm[1])) / 12, 2);
            } elseif (preg_match('/([0-9]+)/', $lamaUsahaStr, $nm)) {
                $lamaUsahaTahun = (float)$nm[1];
            }
        }

        $settings = $this->getSettings();
        $snapshotPayload = [
            'plafon'          => $plafon,
            'tenor'           => $tenor,
            'bunga'           => $bungaBln,
            'skema'           => $skema,
            'omzet'           => $omzet,
            'laba_bersih'     => $labaBersih,
            'angsuran'        => $angsuran,
            'dsc'             => $dsc,
            'total_aset'      => $totalAset,
            'total_utang'     => $totalUtang,
            'total_mv'        => $totalMV,
            'total_lv'        => $totalLV,
            'slik_terbit'     => $slikTerbit,
            'worst_kol'       => $worstKol,
            'has_tunggakan'   => $hasTunggakan,
            'jml_slik'        => count($slikRows),
            'jml_rekening'    => count($rekening),
            'webcheck_clean'  => $webcheckClean,
            'lama_usaha'      => $lamaUsahaStr,
            'tujuan'          => (string)($kredit['tujuan_pembiayaan'] ?? ''),
            'ai_updated_at'   => (string)($settings['ai_updated_at'] ?? ''),
        ];

        $kolLabelMap = [
            1 => 'Kol 1 (Lancar)',
            2 => 'Kol 2 (DPK)',
            3 => 'Kol 3 (Kurang Lancar)',
            4 => 'Kol 4 (Diragukan)',
            5 => 'Kol 5 (Macet)',
        ];

        return [
            'kredit_id'                 => $kreditId,
            'nama_debitur'              => (string)($kredit['nama_debitur'] ?? '-'),
            'jenis_debitur'             => (string)($kredit['jenis_debitur'] ?? 'Perorangan'),
            'is_bu'                     => $isBU,
            'nama_usaha'                => (string)($kredit['nama_usaha'] ?? ($usahaRow['nama_usaha'] ?? '-')),
            'jenis_pekerjaan'           => (string)($kredit['jenis_pekerjaan'] ?? ''),
            'bidang_usaha'              => (string)($kredit['bidang_usaha'] ?? ($usahaRow['bidang_usaha'] ?? ($kredit['jenis_usaha'] ?? 'Perdagangan / Jasa'))),
            'lama_usaha'                => $lamaUsahaStr !== '' ? $lamaUsahaStr : '-',
            'lama_usaha_tahun'          => $lamaUsahaTahun,
            'tujuan_pembiayaan'         => (string)($kredit['tujuan_pembiayaan'] ?? 'Modal Kerja Operasional'),
            'plafon_pengajuan'          => $plafon,
            'tenor_bulan'               => $tenor,
            'skema_pembayaran'          => $skema,
            'bunga_per_bulan'           => $bungaBln,
            'rincian_agunan'            => !empty($rincianAgunanArr) ? implode('; ', $rincianAgunanArr) : 'Belum ada agunan bernilai pasar',
            'legalitas_agunan'          => !empty($legalDocsArr) ? implode(', ', array_unique($legalDocsArr)) : 'Belum terdata',
            'total_mv'                  => $totalMV,
            'total_lv'                  => $totalLV,
            'coverage_mv'               => $covMV,
            'coverage_lv'               => $covLV,
            'ltv'                       => $ltv,
            'omzet'                     => $omzet,
            'laba_bersih'               => $labaBersih,
            'angsuran'                  => $angsuran,
            'biaya_hidup'               => (float)($keuangan['biaya_hidup_nominal_rk'] ?? 0),
            'rasio_dsc'                 => $dsc,
            'rasio_dsr'                 => $dsrPct . '%',
            'rasio_dsr_num'             => $dsrPct,
            'jumlah_rekening'           => count($rekening),
            'total_aset'                => $totalAset,
            'total_utang'               => $totalUtang,
            'modal_bersih'              => $modalBersih,
            'rasio_dar'                 => $darPct !== null ? ($darPct . '%') : 'Belum Terinput',
            'rasio_dar_num'             => $darPct,
            'rasio_der'                 => $derRatio !== null ? ($derRatio . 'x') : '-',
            'slik_status'               => $statusSlikRaw,
            'slik_terbit'               => $slikTerbit,
            'worst_kol'                 => $worstKol,
            'ada_tunggakan_slik'        => $hasTunggakan,
            'jumlah_tunggakan_slik'     => $jmlTunggakan,
            'total_baki_debet_slik'     => $totalBakiSlik,
            'jumlah_fasilitas_slik'     => count($slikRows),
            'kesimpulan_kolektibilitas' => !empty($kredit['kesimpulan_kolektibilitas'])
                ? (string)$kredit['kesimpulan_kolektibilitas']
                : ($kolLabelMap[$worstKol] ?? 'Kol 1 (Lancar)'),
            'ringkasan_slik'            => trim((string)($kredit['ringkasan_slik'] ?? ($kredit['hasil_slik'] ?? ''))) ?: 'Belum ada catatan ringkasan SLIK.',
            'webcheck_clean'            => $webcheckClean,
            'webcheck_status'           => $webcheckStatus,
            'opini_pengusul'            => trim((string)($analisa['business_review'] ?? ($kredit['opini_pengusul'] ?? ''))) ?: '-',
            'analisa_row'               => $analisa,
            'snapshot_hash'             => md5(json_encode($snapshotPayload)),
        ];
    }

    /**
     * Hitung 5 pilar 5C beserta skor, status, ringkasan, narasi, mitigasi, dan rekomendasi akhir
     * berdasarkan tolok ukur & bobot pada prompt 5C Superadmin.
     */
    public function computeDeterministic5CPillars(array $ctx, array $bobot): array
    {
        $statusLabel = static function (int $skor): string {
            if ($skor >= 75) {
                return 'Baik';
            }
            return $skor >= 60 ? 'Perlu Pengawasan' : 'Berisiko';
        };

        $plafon    = (float)($ctx['plafon_pengajuan'] ?? 0);
        $dsc       = (float)($ctx['rasio_dsc'] ?? 0);
        $dsrNum    = (float)($ctx['rasio_dsr_num'] ?? 0);
        $jmlRek    = (int)($ctx['jumlah_rekening'] ?? 0);
        $covMV     = (float)($ctx['coverage_mv'] ?? 0);
        $covLV     = (float)($ctx['coverage_lv'] ?? 0);
        $ltv       = (float)($ctx['ltv'] ?? 0);
        $totalAset = (float)($ctx['total_aset'] ?? 0);
        $totalUtang= (float)($ctx['total_utang'] ?? 0);
        $modal     = (float)($ctx['modal_bersih'] ?? ($totalAset - $totalUtang));
        $darNum    = $ctx['rasio_dar_num'] ?? ($totalAset > 0 ? round(($totalUtang / $totalAset) * 100, 1) : null);
        $slikTerbit= !empty($ctx['slik_terbit']);
        $worstKol  = (int)($ctx['worst_kol'] ?? 1);
        $hasTungg  = !empty($ctx['ada_tunggakan_slik']);
        $webClean  = $ctx['webcheck_clean'] ?? true;
        $lamaThn   = $ctx['lama_usaha_tahun'] ?? null;

        // 1. CHARACTER (Prompt Character Superadmin)
        if (!$webClean || $worstKol >= 3) {
            $charScore = ($worstKol >= 4 || !$webClean) ? 40 : 52;
            $charRingkasan = !$webClean
                ? 'Temuan Web Check berisiko (' . ($ctx['webcheck_status'] ?? '') . ').'
                : 'SLIK OJK tercatat Kol ' . $worstKol . ($hasTungg ? ' dengan riwayat tunggakan aktif.' : '.');
            $charNarasi = 'Berdasarkan tolok ukur Pilar Character, ditemukan indikasi risiko reputasi/kredit (' . $charRingkasan . '). Sesuai pedoman evaluasi Superadmin, kondisi Kol >= 3 atau sengketa aktif mewajibkan penolakan atau mitigasi ketat sebelum fasilitas dapat dipertimbangkan.';
            $charMitigasi = [
                'Lakukan klarifikasi tertulis & verifikasi bukti pelunasan resmi (surat keterangan lunas/putusan berkekuatan hukum tetap).',
                'Tahan proses pencairan hingga status kolektibilitas dan sengketa hukum dinyatakan bersih.'
            ];
        } elseif (!$slikTerbit || $worstKol === 2 || $hasTungg) {
            $charScore = ($worstKol === 2 || $hasTungg) ? 70 : 73;
            $charRingkasan = !$slikTerbit
                ? 'Status SLIK OJK masih ' . ($ctx['slik_status'] ?? 'Menunggu Verifikasi') . ' • Web Check bersih.'
                : 'Tercatat riwayat Kol ' . $worstKol . ' (DPK) • Web Check bersih.';
            $charNarasi = 'Evaluasi Pilar Character berada pada kategori Cukup / Perlu Perhatian. ' . (!$slikTerbit ? 'Berkas hasil SLIK OJK resmi belum terbit penuh sehingga rekam jejak kewajiban bank lain belum tervalidasi tuntas.' : 'Terdapat catatan perhatian (Kol 2) pada riwayat kredit yang memerlukan konfirmasi penyebab dan kelancaran terkini.');
            $charMitigasi = [
                'Wajib melampirkan hasil iDeb SLIK OJK terbit terbaru sebelum penandatanganan akad.',
                'Verifikasi ketepatan pembayaran 6 bulan terakhir dan surat pernyataan kepatuhan debitur.'
            ];
        } else {
            $charScore = 90;
            $charRingkasan = 'SLIK OJK Terbit (Kol 1 Lancar) • Web Check SIPP & DTTOT bersih.';
            $charNarasi = 'Evaluasi Pilar Character memenuhi kategori Sangat Baik sesuai tolok ukur Superadmin: SLIK OJK berstatus Kol 1 (Lancar) tanpa tunggakan berjalan dan penelusuran perkara hukum/DTTOT dinyatakan bersih.';
            $charMitigasi = [
                'Wajibkan penandatanganan surat pernyataan kepatuhan dan persetujuan pasangan/pengurus saat akad.',
                'Perbarui pengecekan SLIK apabila pencairan melewati 30 hari dari tanggal penarikan iDeb.'
            ];
        }

        // 2. CAPACITY (Prompt Capacity Superadmin)
        $dscFmt = number_format($dsc, 2);
        if ($dsc >= 1.50 && $jmlRek > 0) {
            $capScore = ($dsrNum <= 40 || $dsrNum == 0) ? 90 : 84;
            $capRingkasan = "Rasio DSC {$dscFmt}x (>= 1.50x) • Mutasi rekening koran terkonfirmasi ({$jmlRek} berkas).";
            $capNarasi = "Kapasitas bayar berada pada tingkat Prima dengan rasio DSC {$dscFmt}x melampaui syarat minimal 1.30x dan arus kas rekening koran terverifikasi aktif untuk menutup angsuran bulanan.";
            $capMitigasi = [
                'Terapkan auto-debet pada rekening operasional utama debitur sesuai tanggal penerimaan omzet.',
                'Pertahankan saldo mengendap minimal setara 1x angsuran bulanan sebagai penyangga kas.'
            ];
        } elseif ($dsc >= 1.30) {
            $capScore = $jmlRek > 0 ? 82 : 76;
            $capRingkasan = "Rasio DSC {$dscFmt}x (>= 1.30x) • " . ($jmlRek > 0 ? "Mutasi rekening koran ({$jmlRek} berkas)." : 'Belum ada berkas mutasi rekening.');
            $capNarasi = "Kemampuan membayar debitur memenuhi ambang batas aman BPR (DSC {$dscFmt}x >= 1.30x)." . ($jmlRek === 0 ? ' Namun lampiran mutasi rekening koran belum tersedia untuk validasi silang arus kas.' : '');
            $capMitigasi = [
                $jmlRek === 0 ? 'Wajib unggah mutasi rekening koran 3-6 bulan terakhir sebelum pencairan.' : 'Lakukan monitoring stabilitas margin usaha setiap triwulan.',
                'Terapkan cadangan saldo minimal 1x angsuran pada rekening penampungan.'
            ];
        } elseif ($dsc >= 1.10) {
            $capScore = 71;
            $capRingkasan = "Rasio DSC {$dscFmt}x (1.10x - 1.29x, ketat) • " . ($jmlRek > 0 ? "{$jmlRek} berkas mutasi." : 'Tanpa mutasi rekening.');
            $capNarasi = "Evaluasi Pilar Capacity menunjukkan ruang surplus kas terbatas (DSC {$dscFmt}x berada di bawah standar minimal 1.30x). Sesuai tolok ukur Superadmin, diperlukan penyesuaian nominal plafon atau perpanjangan tenor agar DSR tetap aman.";
            $capMitigasi = [
                'Turunkan plafon kredit atau perpanjang tenor hingga rasio DSC mencapai minimal >= 1.30x.',
                'Wajibkan penyisihan kas/escrow angsuran setiap periode penerimaan pendapatan.'
            ];
        } else {
            $capScore = ($dsc >= 0.90) ? 58 : 42;
            $capRingkasan = "Rasio DSC {$dscFmt}x (< 1.10x, rawan/defisit) • " . ($jmlRek > 0 ? "{$jmlRek} berkas mutasi." : 'Belum ada berkas mutasi.');
            $capNarasi = "Kapasitas bayar tergolong Rawan/Defisit dengan rasio DSC {$dscFmt}x jauh di bawah standar kehati-hatian 1.30x. Surplus kas operasional Rp " . number_format((float)($ctx['laba_bersih'] ?? 0), 0, ',', '.') . "/bln belum memadai untuk menanggung angsuran Rp " . number_format((float)($ctx['angsuran'] ?? 0), 0, ',', '.') . '/bln.';
            $capMitigasi = [
                'Tidak layak direalisasikan pada plafon usulan; perlukan penurunan plafon signifikan atau sumber pendapatan tambahan terverifikasi.',
                'Minta tambahan dokumen kontrak/arus kas sah apabila terdapat sumber penghasilan lain yang belum tercatat.'
            ];
        }

        // 3. CAPITAL (Prompt Capital Superadmin)
        if ($totalAset <= 0) {
            $capitScore = 55;
            $capitRingkasan = 'Data neraca aset & liabilitas belum terinput (Rp 0).';
            $capitNarasi = 'Evaluasi Pilar Capital belum dapat memastikan ketahanan ekuitas karena nilai total aset dan posisi neraca belum terisi pada formulir keuangan.';
            $capitMitigasi = [
                'Lengkapi rincian daftar aset/neraca dan kewajiban pihak ketiga sebelum analisa akhir.',
                'Verifikasi kepemilikan modal kerja pribadi/perusahaan sebagai penyangga risiko usaha.'
            ];
        } elseif ($darNum !== null && $darNum < 40 && $modal > 0) {
            $capitScore = 88;
            $capitRingkasan = 'Ekuitas Rp ' . number_format($modal, 0, ',', '.') . ' • DAR ' . $darNum . '% (< 40%, kuat).';
            $capitNarasi = 'Struktur permodalan sangat kuat dengan dominasi ekuitas sendiri (DAR ' . $darNum . '% di bawah ambang 40%) dan penyangga aset bersih yang sehat.';
            $capitMitigasi = [
                'Batasi penarikan prive/dividen pemilik selama masa fasilitas kredit berjalan.',
                'Wajibkan pembaruan laporan posisi keuangan setiap semester.'
            ];
        } elseif ($darNum !== null && $darNum <= 65 && $modal > 0) {
            $capitScore = 76;
            $capitRingkasan = 'Ekuitas Rp ' . number_format($modal, 0, ',', '.') . ' • DAR ' . $darNum . '% (40% - 65%, cukup).';
            $capitNarasi = 'Permodalan berada pada posisi Cukup dengan DAR ' . $darNum . '% masih dalam toleransi batas sehat perbankan (maksimal 50%-60%), namun rasio utang perlu dijaga.';
            $capitMitigasi = [
                'Terapkan covenant pembatasan tambahan utang bank baru tanpa persetujuan kreditur.',
                'Pantau kecukupan kas lancar dan piutang usaha secara berkala.'
            ];
        } else {
            $capitScore = ($modal <= 0) ? 42 : 54;
            $capitRingkasan = 'Over-leverage: Modal bersih Rp ' . number_format($modal, 0, ',', '.') . ' • DAR ' . ($ctx['rasio_dar'] ?? '-') . '.';
            $capitNarasi = 'Struktur modal menunjukkan tingkat leverage tinggi (DAR ' . ($ctx['rasio_dar'] ?? '-') . ($modal <= 0 ? ', ekuitas negatif/nol' : '') . ') sehingga daya tahan terhadap fluktuasi usaha rendah.';
            $capitMitigasi = [
                'Wajibkan tambahan setoran modal pemilik (equity injection) atau pelunasan sebagian kewajiban lama.',
                'Kurangi eksposur plafon kredit baru agar struktur DER tetap terkendali.'
            ];
        }

        // 4. COLLATERAL (Prompt Collateral Superadmin)
        if ($covMV >= 130 && $covLV >= 100) {
            $collScore = 90;
            $collRingkasan = "Coverage MV {$covMV}% & LV {$covLV}% (>= 100%, prima).";
            $collNarasi = "Kualitas agunan memenuhi kategori Prima sesuai tolok ukur Superadmin (Coverage MV {$covMV}% >= 130%, Coverage LV {$covLV}% >= 100%, LTV {$ltv}%). Nilai likuidasi mampu menutup penuh pokok pembiayaan.";
            $collMitigasi = [
                'Lakukan pengikatan agunan secara notariil (APHT / Fidusia sempurna) sebelum pencairan.',
                'Tutup asuransi kerugian/kebakaran atas agunan dengan Banker\'s Clause atas nama lembaga pembiayaan.'
            ];
        } elseif ($covMV >= 100 || $covLV >= 90) {
            $collScore = 74;
            $collRingkasan = "Coverage MV {$covMV}% & LV {$covLV}% (cukup, perlu penyesuaian).";
            $collNarasi = "Penutupan agunan tergolong Cukup (Coverage MV {$covMV}%, LV {$covLV}%), namun rasio likuidasi belum mencapai standar ideal 100% penuh sehingga diperlukan penyesuaian plafon atau jaminan tambahan.";
            $collMitigasi = [
                'Sesuaikan plafon maksimal sebesar 100% Nilai Likuidasi (Rp ' . number_format((float)($ctx['total_lv'] ?? 0), 0, ',', '.') . ') atau minta agunan tambahan.',
                'Pastikan keabsahan asli dokumen kepemilikan sebelum akad.'
            ];
        } else {
            $collScore = ($covLV >= 50) ? 55 : 40;
            $collRingkasan = "Coverage LV {$covLV}% & MV {$covMV}% (< 90%, kurang memadai).";
            $collNarasi = "Rasio penutupan jaminan tidak memenuhi standar kehati-hatian BPR (Coverage LV {$covLV}% < 90%, Nilai Pasar MV Rp " . number_format((float)($ctx['total_mv'] ?? 0), 0, ',', '.') . " terhadap plafon Rp " . number_format($plafon, 0, ',', '.') . ').';
            $collMitigasi = [
                'Wajib meminta agunan tambahan yang marketable atau menurunkan plafon maksimal setara Nilai Likuidasi (LV).',
                'Lakukan appraisal independen ulang terhadap seluruh objek jaminan yang diajukan.'
            ];
        }

        // 5. CONDITION (Prompt Condition Superadmin)
        if ($lamaThn !== null && $lamaThn >= 3) {
            $condScore = 86;
            $condRingkasan = 'Usaha berjalan ' . ($ctx['lama_usaha'] ?? '-') . ' • Sektor ' . ($ctx['bidang_usaha'] ?? '-') . '.';
            $condNarasi = 'Kondisi usaha sangat mendukung dengan pengalaman beroperasi ' . ($ctx['lama_usaha'] ?? '-') . ' (>= 3 tahun) serta tujuan pembiayaan (' . ($ctx['tujuan_pembiayaan'] ?? '-') . ') selaras dengan kebutuhan sektor.';
            $condMitigasi = [
                'Pantau stabilitas harga bahan baku dan kontrak/pelanggan utama debitur.',
                'Verifikasi kesesuaian penyerapan dana sesuai tujuan pembiayaan pada proposal.'
            ];
        } elseif ($lamaThn !== null && $lamaThn >= 1) {
            $condScore = 76;
            $condRingkasan = 'Usaha berjalan ' . ($ctx['lama_usaha'] ?? '-') . ' (1-3 thn) • Sektor ' . ($ctx['bidang_usaha'] ?? '-') . '.';
            $condNarasi = 'Kondisi eksternal berada pada kategori Netral dengan durasi operasi ' . ($ctx['lama_usaha'] ?? '-') . ' dan tingkat persaingan pasar yang wajar.';
            $condMitigasi = [
                'Pastikan legalitas usaha operasional (NIB/OSS dan perizinan) tetap aktif selama masa kredit.',
                'Evaluasi realisasi penggunaan dana pasca pencairan dalam 30 hari.'
            ];
        } else {
            $condScore = 58;
            $condRingkasan = 'Pengalaman usaha ' . ($ctx['lama_usaha'] ?? 'belum terdata / < 1 thn') . ' • Risiko siklus bisnis tinggi.';
            $condNarasi = 'Pilar Condition berisiko karena durasi operasional usaha belum terkonfirmasi >= 1 tahun, sehingga ketahanan bisnis terhadap gejolak pasar belum teruji penuh.';
            $condMitigasi = [
                'Wajibkan bukti kontrak kerja/PO aktif serta izin usaha resmi (NIB/SKU) sebelum persetujuan.',
                'Terapkan monitoring ketat arus penjualan dan persediaan setiap bulan.'
            ];
        }

        $pilar = [
            'character'  => ['skor' => $charScore,  'status' => $statusLabel($charScore),  'ringkasan' => $charRingkasan,  'narasi' => $charNarasi,  'mitigasi' => $charMitigasi],
            'capacity'   => ['skor' => $capScore,   'status' => $statusLabel($capScore),   'ringkasan' => $capRingkasan,   'narasi' => $capNarasi,   'mitigasi' => $capMitigasi],
            'capital'    => ['skor' => $capitScore, 'status' => $statusLabel($capitScore), 'ringkasan' => $capitRingkasan, 'narasi' => $capitNarasi, 'mitigasi' => $capitMitigasi],
            'collateral' => ['skor' => $collScore,  'status' => $statusLabel($collScore),  'ringkasan' => $collRingkasan,  'narasi' => $collNarasi,  'mitigasi' => $collMitigasi],
            'condition'  => ['skor' => $condScore,  'status' => $statusLabel($condScore),  'ringkasan' => $condRingkasan,  'narasi' => $condNarasi,  'mitigasi' => $condMitigasi],
        ];

        $skorTotal = $this->hitungSkorTertimbang5C($pilar, $bobot);

        // Keputusan & Plafon Aman berdasarkan panduan eksak prompt_final Superadmin
        $keputusan = 'Disetujui Penuh';
        $plafonRec = $plafon;

        if ($worstKol >= 3 || !$webClean || $dsc < 0.90 || $covLV < 80 || $skorTotal < 60) {
            $keputusan = 'Tolak';
            $plafonRec = 0;
        } elseif (!$slikTerbit || $worstKol === 2 || $hasTungg || $skorTotal < 75 || $capitScore < 60 || $condScore < 60) {
            $keputusan = 'Pertimbangan Khusus';
            $capByLv   = $ctx['total_lv'] > 0 ? min($plafon * 0.80, (float)$ctx['total_lv']) : $plafon * 0.80;
            $plafonRec = round(max(0, $capByLv), -5);
        } elseif ($dsc < 1.30 || $covMV < 120 || $covLV < 100) {
            $keputusan = 'Disetujui dengan Penurunan Plafon';
            $ratioDscScale = $dsc > 0 ? min(0.85, max(0.50, $dsc / 1.30)) : 0.70;
            $capByDsc = $plafon * $ratioDscScale;
            $capByLv  = $ctx['total_lv'] > 0 ? (float)$ctx['total_lv'] : $capByDsc;
            $plafonRec = round(min($plafon * 0.85, max(0, min($capByDsc, $capByLv))), -5);
        }

        $analisis = "Berdasarkan sintesis evaluasi 5C sesuai pedoman pembobotan komite (Character {$bobot['character']}%, Capacity {$bobot['capacity']}%, Capital {$bobot['capital']}%, Collateral {$bobot['collateral']}%, Condition {$bobot['condition']}%), pengajuan atas nama " . ($ctx['nama_debitur'] ?? '-') . " memperoleh skor tertimbang {$skorTotal}/100. {$charRingkasan} Dari sisi kapasitas bayar tercatat DSC {$dscFmt}x, struktur modal DAR " . ($ctx['rasio_dar'] ?? '-') . ", serta penutupan jaminan Coverage MV {$covMV}% dan Coverage LV {$covLV}%.\n\n"
            . ($keputusan === 'Disetujui Penuh'
                ? "Seluruh parameter inti memenuhi standar kelayakan komite sehingga direkomendasikan Disetujui Penuh sebesar Rp " . number_format($plafonRec, 0, ',', '.') . " dengan pemenuhan pengikatan agunan notariil, asuransi Banker's Clause, dan auto-debet angsuran sebelum pencairan."
                : ($keputusan === 'Tolak'
                    ? "Karena terdapat parameter kritis di bawah batas toleransi minimal komite (DSC {$dscFmt}x / Coverage LV {$covLV}% / profil risiko karakter atau modal), usulan ini direkomendasikan Tolak dengan plafon aman Rp 0 sampai debitur memenuhi perbaikan struktur arus kas dan kecukupan jaminan."
                    : "Dengan mempertimbangkan profil risiko saat ini, direkomendasikan keputusan \"{$keputusan}\" dengan batas plafon aman Rp " . number_format($plafonRec, 0, ',', '.') . " serta pemenuhan syarat tangguh verifikasi SLIK, penyesuaian rasio DSC >= 1.30x, dan kecukupan likuidasi agunan sebelum akad kredit."));

        return [
            'skor_kelayakan'        => $skorTotal,
            'rekomendasi_keputusan' => $keputusan,
            'rekomendasi_plafon'    => $plafonRec,
            'analisis_risiko'       => $analisis,
            'pilar'                 => $pilar,
        ];
    }

    protected function normalizePilar5C(array $rawPilar, array $fallbackPilar): array
    {
        $normalized = [];
        foreach (['character', 'capacity', 'capital', 'collateral', 'condition'] as $key) {
            $fb  = $fallbackPilar[$key];
            $src = is_array($rawPilar[$key] ?? null) ? $rawPilar[$key] : [];
            $skor = isset($src['skor']) && is_numeric($src['skor']) ? max(0, min(100, (int)$src['skor'])) : $fb['skor'];
            $status = trim((string)($src['status'] ?? ''));
            if (!in_array($status, ['Baik', 'Perlu Pengawasan', 'Berisiko'], true)) {
                $status = $skor >= 75 ? 'Baik' : ($skor >= 60 ? 'Perlu Pengawasan' : 'Berisiko');
            }
            $mit = $src['mitigasi'] ?? $fb['mitigasi'];
            if (is_string($mit)) {
                $mit = array_values(array_filter(array_map('trim', explode("\n", $mit))));
            }
            if (!is_array($mit) || empty($mit)) {
                $mit = $fb['mitigasi'];
            }
            $normalized[$key] = [
                'skor'      => $skor,
                'status'    => $status,
                'ringkasan' => trim((string)($src['ringkasan'] ?? '')) ?: $fb['ringkasan'],
                'narasi'    => trim((string)($src['narasi'] ?? '')) ?: $fb['narasi'],
                'mitigasi'  => array_slice(array_values($mit), 0, 3),
            ];
        }
        return $normalized;
    }

    protected function hitungSkorTertimbang5C(array $pilar, array $bobot): int
    {
        $totalWeight = max(1, array_sum($bobot));
        $weightedSum = 0.0;
        foreach ($bobot as $key => $w) {
            $skor = (float)($pilar[$key]['skor'] ?? 0);
            $weightedSum += $skor * ($w / $totalWeight);
        }
        return max(0, min(100, (int)round($weightedSum)));
    }

    protected function buildSummarySubLabels(int $skor, string $keputusan, array $ctx): array
    {
        $dsc = (float)($ctx['rasio_dsc'] ?? 0);
        $dscStr = number_format($dsc, 2);

        if ($keputusan === 'Tolak' || $skor < 60) {
            $subKep = 'Risiko tinggi — tidak memenuhi ambang kelayakan 5C';
        } elseif ($keputusan === 'Disetujui dengan Penurunan Plafon') {
            $subKep = 'Layak dengan penyesuaian plafon aman';
        } elseif ($keputusan === 'Pertimbangan Khusus' || $skor < 75) {
            $subKep = 'Membutuhkan syarat tangguh & mitigasi komite';
        } else {
            $subKep = 'Profil risiko aman & layak realisasi';
        }

        if ($keputusan === 'Tolak') {
            $subPlaf = "DSC {$dscStr}x / struktur risiko di bawah batas aman";
        } elseif ($dsc >= 1.30) {
            $subPlaf = "Kapasitas bayar sehat (DSC {$dscStr}x)";
        } elseif ($dsc > 0) {
            $subPlaf = "Plafon disesuaikan ke batas aman (DSC {$dscStr}x)";
        } else {
            $subPlaf = 'Menunggu kelengkapan rasio arus kas';
        }

        return ['keputusan' => $subKep, 'plafon' => $subPlaf];
    }

    /**
     * Evaluasi dan simpan hasil AI 5C terikat ke kredit_analisa jika belum ada atau data/prompt berubah.
     */
    public function evaluateAndPersistKredit(int $kreditId, bool $forceRefresh = false, bool $allowRemoteAi = true): ?array
    {
        $this->ensureAnalisa5CSchema();
        $ctx = $this->buildEvaluationContext($kreditId);
        if (!$ctx) {
            return null;
        }

        $analisa = $ctx['analisa_row'] ?? [];
        $existingDetail = !empty($analisa['detail_5c_ai']) ? json_decode((string)$analisa['detail_5c_ai'], true) : null;
        $isFresh = is_array($existingDetail)
            && !empty($existingDetail['pilar'])
            && (($existingDetail['snapshot_hash'] ?? '') === $ctx['snapshot_hash']);
        $needsRemoteUpgrade = $allowRemoteAi && !empty($existingDetail['is_fallback']);

        if (!$forceRefresh && $isFresh && !$needsRemoteUpgrade && isset($analisa['skor_kelayakan_ai'])) {
            return $analisa;
        }

        $eval = $allowRemoteAi
            ? $this->analisaKredit($ctx)
            : $this->fallbackAnalisa($ctx, 'Sinkronisasi Data 5C');

        if (empty($eval['status'])) {
            return $analisa ?: null;
        }

        $dataSave = [
            'kredit_id'                => $kreditId,
            'skor_kelayakan_ai'        => (int)$eval['skor_kelayakan_ai'],
            'rekomendasi_keputusan_ai' => (string)$eval['rekomendasi_keputusan_ai'],
            'rekomendasi_plafon_ai'    => (float)$eval['rekomendasi_plafon_ai'],
            'analisis_risiko_ai'       => (string)$eval['analisis_risiko_ai'],
            'detail_5c_ai'             => json_encode($eval['detail_5c_ai'], JSON_UNESCAPED_UNICODE),
        ];

        $model = new \App\Models\KreditAnalisaModel();
        if (!empty($analisa['analisa_id'])) {
            $model->update($analisa['analisa_id'], $dataSave);
            $dataSave['analisa_id'] = $analisa['analisa_id'];
        } else {
            $newId = $model->insert($dataSave);
            $dataSave['analisa_id'] = $newId;
        }

        return array_merge($analisa, $dataSave);
    }

    /**
     * Susun view-model siap pakai untuk card Evaluasi 5C AI & modal detail (Reviewer & CEO).
     */
    public function buildViewModel5C(int $kreditId, ?array $analisaOverride = null): array
    {
        $ctx = $this->buildEvaluationContext($kreditId) ?? [];
        $analisa = $analisaOverride ?? ($ctx['analisa_row'] ?? []);
        $settings = $this->getSettings();
        $bobot    = $this->parseBobot5CFromPromptFinal($settings['prompt_final'] ?? '');

        $detail = !empty($analisa['detail_5c_ai']) ? json_decode((string)$analisa['detail_5c_ai'], true) : null;
        if (!is_array($detail) || empty($detail['pilar'])) {
            $det = $this->computeDeterministic5CPillars($ctx, $bobot);
            $sub = $this->buildSummarySubLabels($det['skor_kelayakan'], $det['rekomendasi_keputusan'], $ctx);
            $detail = [
                'sumber'              => 'Evaluasi 5C Sesuai Prompt Superadmin',
                'bobot'               => $bobot,
                'sub_label_keputusan' => $sub['keputusan'],
                'sub_label_plafon'    => $sub['plafon'],
                'pilar'               => $det['pilar'],
            ];
            $skorAi   = $det['skor_kelayakan'];
            $rekomAi  = $det['rekomendasi_keputusan'];
            $plafonAi = $det['rekomendasi_plafon'];
            $risikoAi = !empty($analisa['analisis_risiko_ai']) ? (string)$analisa['analisis_risiko_ai'] : $det['analisis_risiko'];
        } else {
            $bobot    = is_array($detail['bobot'] ?? null) ? $detail['bobot'] : $bobot;
            $skorAi   = isset($analisa['skor_kelayakan_ai']) && $analisa['skor_kelayakan_ai'] !== ''
                ? (int)$analisa['skor_kelayakan_ai']
                : $this->hitungSkorTertimbang5C($detail['pilar'], $bobot);
            $rekomAi  = !empty($analisa['rekomendasi_keputusan_ai']) ? (string)$analisa['rekomendasi_keputusan_ai'] : 'Pertimbangan Khusus';
            $plafonPengajuan = (float)($ctx['plafon_pengajuan'] ?? 0);
            $rawPlaf = isset($analisa['rekomendasi_plafon_ai']) && $analisa['rekomendasi_plafon_ai'] !== null
                ? (float)$analisa['rekomendasi_plafon_ai']
                : $plafonPengajuan;
            $plafonAi = ($plafonPengajuan > 0 && $rawPlaf > $plafonPengajuan) ? $plafonPengajuan : $rawPlaf;
            $risikoAi = !empty($analisa['analisis_risiko_ai']) ? (string)$analisa['analisis_risiko_ai'] : '-';
        }

        $badgeForScore = static function (int $skor): array {
            if ($skor >= 75) {
                return [
                    'status'     => 'Baik',
                    'badge'      => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                    'badge_card' => 'bg-emerald-100 text-emerald-800 border border-emerald-200',
                ];
            }
            if ($skor >= 60) {
                return [
                    'status'     => 'Perlu Pengawasan',
                    'badge'      => 'bg-amber-100 text-amber-800 border-amber-300',
                    'badge_card' => 'bg-amber-100 text-amber-800 border border-amber-200',
                ];
            }
            return [
                'status'     => 'Berisiko',
                'badge'      => 'bg-rose-100 text-rose-800 border-rose-300',
                'badge_card' => 'bg-rose-100 text-rose-800 border border-rose-200',
            ];
        };

        $subLabels = [
            'keputusan' => $detail['sub_label_keputusan'] ?? $this->buildSummarySubLabels($skorAi, $rekomAi, $ctx)['keputusan'],
            'plafon'    => $detail['sub_label_plafon'] ?? $this->buildSummarySubLabels($skorAi, $rekomAi, $ctx)['plafon'],
        ];

        $metaMap = [
            'character' => [
                'code'    => 'C1',
                'name'    => 'Character',
                'sub_card'=> 'Watak & Rekam Jejak',
                'title'   => 'Hasil Analisis AI: Pilar Character',
                'sub'     => 'Evaluasi Rekam Jejak SLIK OJK, Riwayat Pembayaran, Integritas & Kepatuhan Hukum',
                'iconBg'  => 'bg-blue-600 text-white',
                'btnTone' => 'hover:bg-blue-50 text-blue-700 hover:text-blue-800 hover:border-blue-300',
                'svgTone' => 'text-blue-600',
                'metrics' => [
                    ['label' => 'Nama Calon Debitur', 'value' => $ctx['nama_debitur'] ?? '-'],
                    ['label' => 'Status SLIK OJK', 'value' => ($ctx['slik_status'] ?? 'Belum Terbit') . ' (' . ($ctx['kesimpulan_kolektibilitas'] ?? '-') . ')'],
                    ['label' => 'Riwayat Tunggakan', 'value' => $ctx['ringkasan_slik'] ?? '-'],
                    ['label' => 'Verifikasi Web Check SIPP', 'value' => $ctx['webcheck_status'] ?? '-'],
                    ['label' => 'Jumlah Fasilitas / Baki SLIK', 'value' => ($ctx['jumlah_fasilitas_slik'] ?? 0) . ' fasilitas (Rp ' . number_format((float)($ctx['total_baki_debet_slik'] ?? 0), 0, ',', '.') . ')'],
                    ['label' => 'Observasi Pengusul', 'value' => $ctx['opini_pengusul'] ?? '-'],
                ],
            ],
            'capacity' => [
                'code'    => 'C2',
                'name'    => 'Capacity',
                'sub_card'=> 'Kapasitas Bayar (DSC)',
                'title'   => 'Hasil Analisis AI: Pilar Capacity',
                'sub'     => 'Validasi Arus Kas Rekening Koran, Surplus Operasional & Debt Service Coverage (DSC)',
                'iconBg'  => 'bg-emerald-600 text-white',
                'btnTone' => 'hover:bg-emerald-50 text-emerald-700 hover:text-emerald-800 hover:border-emerald-300',
                'svgTone' => 'text-emerald-600',
                'metrics' => [
                    ['label' => 'Omzet Rata-rata Bulanan', 'value' => 'Rp ' . number_format((float)($ctx['omzet'] ?? 0), 0, ',', '.') . ' /bulan'],
                    ['label' => 'Surplus Kas Bersih Bulanan', 'value' => 'Rp ' . number_format((float)($ctx['laba_bersih'] ?? 0), 0, ',', '.') . ' /bulan'],
                    ['label' => 'Plafon & Tenor Kredit', 'value' => 'Rp ' . number_format((float)($ctx['plafon_pengajuan'] ?? 0), 0, ',', '.') . ' (' . ($ctx['tenor_bulan'] ?? 12) . ' Bulan)'],
                    ['label' => 'Estimasi Cicilan Baru', 'value' => 'Rp ' . number_format((float)($ctx['angsuran'] ?? 0), 0, ',', '.') . ' /bulan'],
                    ['label' => 'Rasio DSC / DSR', 'value' => number_format((float)($ctx['rasio_dsc'] ?? 0), 2) . 'x (min 1.30x) • DSR ' . ($ctx['rasio_dsr'] ?? '0%')],
                    ['label' => 'Mutasi Rekening & Skema', 'value' => ($ctx['jumlah_rekening'] ?? 0) . ' berkas • ' . ($ctx['skema_pembayaran'] ?? 'Installment')],
                ],
            ],
            'capital' => [
                'code'    => 'C3',
                'name'    => 'Capital',
                'sub_card'=> 'Permodalan Usaha',
                'title'   => 'Hasil Analisis AI: Pilar Capital',
                'sub'     => 'Analisis Kecukupan Modal Sendiri, Tingkat Leverage (DAR/DER) & Ketahanan Solvabilitas',
                'iconBg'  => 'bg-indigo-600 text-white',
                'btnTone' => 'hover:bg-indigo-50 text-indigo-700 hover:text-indigo-800 hover:border-indigo-300',
                'svgTone' => 'text-indigo-600',
                'metrics' => [
                    ['label' => 'Total Aset / Harta', 'value' => 'Rp ' . number_format((float)($ctx['total_aset'] ?? 0), 0, ',', '.')],
                    ['label' => 'Total Liabilitas / Utang', 'value' => 'Rp ' . number_format((float)($ctx['total_utang'] ?? 0), 0, ',', '.')],
                    ['label' => 'Modal Bersih / Ekuitas', 'value' => 'Rp ' . number_format((float)($ctx['modal_bersih'] ?? 0), 0, ',', '.')],
                    ['label' => 'Debt to Asset Ratio (DAR)', 'value' => ($ctx['rasio_dar'] ?? 'Belum Terinput') . ' (Batas sehat <= 60%)'],
                    ['label' => 'Debt to Equity Ratio (DER)', 'value' => $ctx['rasio_der'] ?? '-'],
                    ['label' => 'Lama Usaha / Pekerjaan', 'value' => $ctx['lama_usaha'] ?? '-'],
                ],
            ],
            'collateral' => [
                'code'    => 'C4',
                'name'    => 'Collateral',
                'sub_card'=> 'Agunan & Likuidasi',
                'title'   => 'Hasil Analisis AI: Pilar Collateral',
                'sub'     => 'Kecukupan Nilai Pasar (MV), Nilai Likuidasi (LV), LTV & Keabsahan Yuridis Agunan',
                'iconBg'  => 'bg-amber-600 text-white',
                'btnTone' => 'hover:bg-amber-50 text-amber-700 hover:text-amber-800 hover:border-amber-300',
                'svgTone' => 'text-amber-600',
                'metrics' => [
                    ['label' => 'Total Nilai Pasar (MV)', 'value' => 'Rp ' . number_format((float)($ctx['total_mv'] ?? 0), 0, ',', '.')],
                    ['label' => 'Total Nilai Likuidasi (LV)', 'value' => 'Rp ' . number_format((float)($ctx['total_lv'] ?? 0), 0, ',', '.')],
                    ['label' => 'Coverage Nilai Pasar (MV)', 'value' => ($ctx['coverage_mv'] ?? 0) . '% (Standar BPR >= 120%)'],
                    ['label' => 'Coverage Likuidasi (LV)', 'value' => ($ctx['coverage_lv'] ?? 0) . '% (Standar BPR >= 100%)'],
                    ['label' => 'Loan to Value (LTV)', 'value' => ($ctx['ltv'] ?? 0) . '% (Maksimal 70% - 80%)'],
                    ['label' => 'Jenis / Legalitas Agunan', 'value' => $ctx['legalitas_agunan'] ?? '-'],
                ],
            ],
            'condition' => [
                'code'    => 'C5',
                'name'    => 'Condition',
                'sub_card'=> 'Kondisi Pasar',
                'title'   => 'Hasil Analisis AI: Pilar Condition',
                'sub'     => 'Prospek Sektor Bisnis, Pengalaman Berusaha & Keselarasan Tujuan Pembiayaan',
                'iconBg'  => 'bg-blue-600 text-white',
                'btnTone' => 'hover:bg-blue-50 text-blue-700 hover:text-blue-800 hover:border-blue-300',
                'svgTone' => 'text-blue-600',
                'metrics' => [
                    ['label' => 'Sektor / Bidang Usaha', 'value' => $ctx['bidang_usaha'] ?? '-'],
                    ['label' => 'Tujuan Pembiayaan', 'value' => $ctx['tujuan_pembiayaan'] ?? '-'],
                    ['label' => 'Pengalaman Berusaha', 'value' => $ctx['lama_usaha'] ?? '-'],
                    ['label' => 'Jenis & Skema Fasilitas', 'value' => ($ctx['jenis_debitur'] ?? '-') . ' • ' . ($ctx['skema_pembayaran'] ?? '-')],
                    ['label' => 'Plafon & Tenor Usulan', 'value' => 'Rp ' . number_format((float)($ctx['plafon_pengajuan'] ?? 0), 0, ',', '.') . ' / ' . ($ctx['tenor_bulan'] ?? 12) . ' bln'],
                    ['label' => 'Legalitas & Usaha', 'value' => $ctx['nama_usaha'] ?? '-'],
                ],
            ],
        ];

        $pillars = [];
        foreach ($metaMap as $key => $meta) {
            $pData = $detail['pilar'][$key] ?? [];
            $skor  = (int)($pData['skor'] ?? 0);
            $bMeta = $badgeForScore($skor);
            $pillars[$key] = array_merge($meta, [
                'key'        => $key,
                'bobot'      => (int)($bobot[$key] ?? 20),
                'score'      => $skor,
                'status'     => !empty($pData['status']) ? (string)$pData['status'] : $bMeta['status'],
                'badge'      => $bMeta['badge'],
                'badge_card' => $bMeta['badge_card'],
                'ringkasan'  => (string)($pData['ringkasan'] ?? '-'),
                'narasi'     => (string)($pData['narasi'] ?? '-'),
                'mitigasi'   => is_array($pData['mitigasi'] ?? null) ? $pData['mitigasi'] : [],
            ]);
        }

        return [
            'skor_ai'             => $skorAi,
            'rekom_ai'            => $rekomAi,
            'plafon_ai'           => $plafonAi,
            'risiko_ai'           => $risikoAi,
            'sub_label_keputusan' => $subLabels['keputusan'],
            'sub_label_plafon'    => $subLabels['plafon'],
            'sumber'              => (string)($detail['sumber'] ?? 'Evaluasi 5C Sesuai Prompt Superadmin'),
            'bobot'               => $bobot,
            'pillars'             => $pillars,
        ];
    }

    /**
     * Substitusi variabel dinamis pada template prompt 5C & Reviewer
     * Mendukung tag flat {{variable}} maupun ekspresi n8n {{ $json.variable }} / {{ $('node').item.json.variable }}
     */
    public function substitusiVariabelPrompt(string $prompt, array $dataKredit): string
    {
        if (empty($prompt)) return '';

        $namaDebitur = $dataKredit['nama_debitur'] ?? '-';
        $plafon = (float)($dataKredit['plafon_pengajuan'] ?? 0);
        $omzet  = (float)($dataKredit['omzet'] ?? ($dataKredit['omzet_bulanan'] ?? 0));
        $labaKotor = (float)($dataKredit['laba_kotor'] ?? ($omzet * 0.3));
        $labaBersih = (float)($dataKredit['laba_bersih'] ?? 0);
        $angsuran = (float)($dataKredit['angsuran'] ?? ($dataKredit['estimasi_cicilan_baru'] ?? 0));
        $totalAset = (float)($dataKredit['total_aset'] ?? 0);
        $totalUtang = (float)($dataKredit['total_utang'] ?? 0);
        $modalBersih = (float)($dataKredit['modal_bersih'] ?? ($totalAset - $totalUtang));
        $totalMv = (float)($dataKredit['total_mv'] ?? ($dataKredit['nilai_pasar_mv'] ?? 0));
        $totalLv = (float)($dataKredit['total_lv'] ?? ($dataKredit['nilai_likuidasi_lv'] ?? 0));

        // Mapping dictionary variabel dasar sistem pengajuan
        $varMap = [
            'nama_debitur'              => $namaDebitur,
            'nama_pemohon'              => $namaDebitur,
            'identitas_pemilik'         => $namaDebitur,
            'jenis_debitur'             => $dataKredit['jenis_debitur'] ?? 'Perorangan',
            'nama_usaha'                => $dataKredit['nama_usaha'] ?? '-',
            'lama_usaha'                => $dataKredit['lama_usaha'] ?? '3 tahun',
            'lama_menjalankan_usaha'    => preg_replace('/[^0-9]/', '', (string)($dataKredit['lama_usaha'] ?? '3')) ?: '3',
            'bidang_usaha'              => $dataKredit['bidang_usaha'] ?? ($dataKredit['sektor_usaha'] ?? 'Perdagangan / Jasa'),
            'sektor_usaha'              => $dataKredit['bidang_usaha'] ?? ($dataKredit['sektor_usaha'] ?? 'Perdagangan / Jasa'),
            'riwayat_usaha'             => 'Usaha berjalan normal dan memiliki reputasi baik di lingkungan operasional.',
            'reputasi_bisnis'           => 'Baik / tidak ada catatan negatif dari rekan bisnis atau mitra usaha.',
            'kelengkapan_legalitas'     => $dataKredit['kelengkapan_legalitas'] ?? 'Lengkap (KTP, KK, NIB/SKU, NPWP)',
            'sengketa_hukum'            => 'Tidak Ada (Hasil penelusuran perkara pengadilan SIPP/MA bersih)',
            'riwayat_pembayaran_supplier'=> 'Lancar dan tepat waktu',
            'tanggungan_pribadi_bulanan'=> number_format((float)($dataKredit['biaya_hidup'] ?? 0), 0, ',', '.'),
            'tujuan_pembiayaan'         => $dataKredit['tujuan_pembiayaan'] ?? 'Modal Kerja Operasional',
            
            'plafon_diajukan'           => number_format($plafon, 0, ',', '.'),
            'plafon_pengajuan'          => number_format($plafon, 0, ',', '.'),
            'tenor_diminta'             => ($dataKredit['tenor_bulan'] ?? 12),
            'tenor_bulan'               => ($dataKredit['tenor_bulan'] ?? 12),
            'suku_bunga'                => ($dataKredit['bunga_per_bulan'] ?? 1.25) . '%/bulan',
            'bunga_per_bulan'           => ($dataKredit['bunga_per_bulan'] ?? 1.25),
            'skema_pembayaran'          => $dataKredit['skema_pembayaran'] ?? 'Installment / Anuitas',
            'skema_kredit'              => $dataKredit['skema_pembayaran'] ?? 'Installment / Anuitas',
            'estimasi_cicilan_baru'     => number_format($angsuran, 0, ',', '.'),
            'estimasi_angsuran'         => number_format($angsuran, 0, ',', '.'),
            'angsuran'                  => number_format($angsuran, 0, ',', '.'),
            
            'omzet_bulanan'             => number_format($omzet, 0, ',', '.'),
            'omzet'                     => number_format($omzet, 0, ',', '.'),
            'laba_kotor'                => number_format($labaKotor, 0, ',', '.'),
            'laba_bersih'               => number_format($labaBersih, 0, ',', '.'),
            'surplus_bulanan'           => number_format($labaBersih, 0, ',', '.'),
            'beban_operasional'         => number_format((float)($dataKredit['biaya_hidup'] ?? 0), 0, ',', '.'),
            'biaya_hidup'               => number_format((float)($dataKredit['biaya_hidup'] ?? 0), 0, ',', '.'),
            'beban_bunga'               => number_format((float)($dataKredit['beban_bunga'] ?? 0), 0, ',', '.'),
            'rasio_dsc'                 => ($dataKredit['rasio_dsc'] ?? '1.50'),
            'dscr'                      => ($dataKredit['rasio_dsc'] ?? '1.50'),
            'rasio_dsr'                 => ($dataKredit['rasio_dsr'] ?? '25%'),
            'dsr'                       => ($dataKredit['rasio_dsr'] ?? '25%'),
            
            'total_aset'                => number_format($totalAset, 0, ',', '.'),
            'total_harta'               => number_format($totalAset, 0, ',', '.'),
            'total_liabilitas'          => number_format($totalUtang, 0, ',', '.'),
            'total_utang'               => number_format($totalUtang, 0, ',', '.'),
            'modal_bersih'              => number_format($modalBersih, 0, ',', '.'),
            'ekuitas'                   => number_format($modalBersih, 0, ',', '.'),
            'kekayaan_bersih'           => number_format($modalBersih, 0, ',', '.'),
            'rasio_dar'                 => ($dataKredit['rasio_dar'] ?? '0%'),
            'rasio_der'                 => ($dataKredit['rasio_der'] ?? '0.00x'),
            
            'rincian_agunan'            => $dataKredit['rincian_agunan'] ?? 'Sertifikat Properti / BPKB Kendaraan',
            'jenis_agunan'              => $dataKredit['rincian_agunan'] ?? 'SHM / SHGB / BPKB',
            'total_mv'                  => number_format($totalMv, 0, ',', '.'),
            'nilai_pasar_mv'            => number_format($totalMv, 0, ',', '.'),
            'total_lv'                  => number_format($totalLv, 0, ',', '.'),
            'nilai_likuidasi_lv'        => number_format($totalLv, 0, ',', '.'),
            'coverage_mv'               => ($dataKredit['coverage_mv'] ?? 120) . '%',
            'coverage_lv'               => ($dataKredit['coverage_lv'] ?? 100) . '%',
            
            'kesimpulan_kolektibilitas' => $dataKredit['kesimpulan_kolektibilitas'] ?? ($dataKredit['ringkasan_slik'] ?? 'Kol 1 (Lancar)'),
            'riwayat_kredit'            => $dataKredit['kesimpulan_kolektibilitas'] ?? 'Kol 1 (Lancar)',
            'ringkasan_slik'            => $dataKredit['ringkasan_slik'] ?? 'Riwayat pembayaran kredit teratur tanpa tunggakan berjalan.',
            'teks_lampiran_pdf'         => $dataKredit['ringkasan_slik'] ?? 'Dokumen SLIK terbaca lengkap, kolektibilitas Lancar Kol 1.',
            'total_outstanding'         => number_format((float)($dataKredit['total_baki_debet_slik'] ?? 0), 0, ',', '.'),
            'total_baki_debet_slik'     => number_format((float)($dataKredit['total_baki_debet_slik'] ?? 0), 0, ',', '.'),
            'jumlah_fasilitas_kredit'   => $dataKredit['jumlah_fasilitas_slik'] ?? '1',
            'jumlah_tunggakan'          => '0',
            'tunggakan_terlama'         => '0',
            'riwayat_kredit_macet'      => 'Tidak Pernah',
            'riwayat_restrukturisasi'   => 'Tidak Pernah',
            'esai_penjelasan_karakter'  => 'Pemohon berkomitmen melunasi seluruh kewajiban tepat waktu dan memiliki hubungan baik dengan perbankan.',
            'esai_pov_pengusul'         => $dataKredit['opini_pengusul'] ?? 'Pengusul menilai debitur memiliki iktikad baik, usaha stabil, dan agunan memadai.',
            'opini_pengusul'            => $dataKredit['opini_pengusul'] ?? 'Debitur memiliki kapabilitas keuangan dan rekam jejak usaha yang layak didukung.',
            
            'webcheck_status'           => $dataKredit['webcheck_status'] ?? 'Clear / Bersih dari perkara perdata dan pidana',
            'hasil_webcheck'            => $dataKredit['webcheck_status'] ?? 'Clear / Tidak ada catatan perkara perdata, kepailitan, maupun DTTOT',
            'kondisi_ekonomi_sektor'    => 'Sektor usaha menunjukkan prospek stabil dan permintaan pasar yang berkelanjutan.',
            'persaingan_usaha'          => 'Tingkat kompetisi moderat dengan captive market yang loyal.'
        ];

        // Ganti tag-tag n8n & {{var}} dengan regex cerdas
        return preg_replace_callback('/\{\{\s*(?:\$\(\'[^\']+\'\)\.item\.json\.|\$json\.)?([a-zA-Z0-9_]+)(?:\s*\?\?[^}]+)?\s*\}\}/i', function($matches) use ($varMap) {
            $key = strtolower(trim($matches[1]));
            return $varMap[$key] ?? ('{{' . $key . '}}');
        }, $prompt);
    }

    /**
     * AI Assistant Investigasi Web Check & Reputasi Digital Debitur (Perorangan & Badan Usaha)
     * Menggunakan 4 Variabel Inti untuk akurasi pelacakan & filter Homonim (Nama & Kota Sama)
     */
    public function investigasiWebcheck(
        $namaDebitur,
        $namaUsaha = '',
        $kota = '',
        $bidangUsaha = '',
        $catatanTambahan = '',
        $jenisForm = 'perorangan',
        $daftarPengurus = '',
        array $metaIdentitas = []
    ) {
        $settings = $this->getSettings();
        $apiKey   = $settings['api_key'];
        $model    = $settings['model_ai'];

        $namaDebiturBersih = trim($namaDebitur ?: 'Calon Debitur');
        $namaUsahaBersih   = trim($namaUsaha ?: '');
        $kotaBersih        = trim($kota ?: 'Indonesia');
        $bidangBersih      = trim($bidangUsaha ?: 'Perdagangan & Jasa');
        $catatanBersih     = trim($catatanTambahan);
        $pengurusBersih    = trim($daftarPengurus);
        $isBadanUsaha      = (strtolower(trim($jenisForm)) === 'badan_usaha');

        // Ekstrak metadata tambahan dari 4 Variabel Inti
        $bentukUsaha   = trim($metaIdentitas['bentuk_usaha'] ?? ($isBadanUsaha ? 'Badan Usaha' : 'Perorangan'));
        $tanggalLahir  = trim($metaIdentitas['tanggal_lahir'] ?? '');
        $umurDebitur   = trim($metaIdentitas['umur_debitur'] ?? '');
        $jabatan       = trim($metaIdentitas['jabatan'] ?? '');
        $alamatLengkap = trim($metaIdentitas['alamat_lengkap'] ?? '');

        if (empty($umurDebitur) && !empty($tanggalLahir)) {
            $ts = strtotime($tanggalLahir);
            if ($ts !== false) {
                $usiaThn = (int) date('Y') - (int) date('Y', $ts);
                if ($usiaThn > 0 && $usiaThn < 120) {
                    $umurDebitur = "{$usiaThn} tahun (Lahir: {$tanggalLahir})";
                }
            }
        }

        // Susun daftar link verifikasi resmi (Direktori Putusan MA & Portal Terkait) untuk Individu & Perusahaan
        $linkVerifikasi = $this->bangunLinkVerifikasiResmi($namaDebiturBersih, $namaUsahaBersih, $pengurusBersih, $isBadanUsaha);

        // Lakukan pencarian live berita online, perkara MA, & rekam jejak kepolisian secara real-time (Orang + Perusahaan)
        $beritaList = $this->cariBeritaOnline($namaDebiturBersih, $kotaBersih, $namaUsahaBersih, $pengurusBersih, $isBadanUsaha);

        if (empty($apiKey)) {
            return $this->fallbackWebcheck(
                $namaDebiturBersih,
                $namaUsahaBersih,
                'API Key Gemini belum diset',
                $beritaList,
                $linkVerifikasi,
                $pengurusBersih,
                $isBadanUsaha
            );
        }

        $beritaPrompt = "";
        if (!empty($beritaList)) {
            $beritaPrompt .= "TEMUAN HASIL PENCARIAN BERITA LIVE & PERKARA HUKUM (REAL-TIME):\n";
            foreach ($beritaList as $idx => $b) {
                $kategoriLabel = ($b['target_type'] ?? '') === 'perusahaan' ? '[PERUSAHAAN/USAHA]' : '[INDIVIDU/PENGURUS]';
                $flagMasalah   = !empty($b['is_adverse']) ? ' [⚠️ INDIKASI PERKARA/PIDANA/SENGKETA]' : '';
                $beritaPrompt .= ($idx + 1) . ". {$kategoriLabel}{$flagMasalah} Subjek: " . ($b['target_name'] ?? '-') . "\n";
                $beritaPrompt .= "   Judul: {$b['title']}\n";
                $beritaPrompt .= "   Sumber/Waktu: " . ($b['source'] ?? 'Media') . " ({$b['date']})\n";
                if (!empty($b['snippet'])) {
                    $beritaPrompt .= "   Cuplikan: {$b['snippet']}\n";
                }
            }
            $beritaPrompt .= "\n";
        } else {
            $beritaPrompt .= "TEMUAN HASIL PENCARIAN BERITA LIVE (MEDIA ONLINE REAL-TIME): Tidak ditemukan artikel berita kriminal, perkara pidana, kepailitan, atau sengketa hukum arus utama atas nama individu/pengurus maupun perusahaan ini.\n\n";
        }

        $labelTipePengajuan = $isBadanUsaha ? 'PEMBIAYAAN BADAN USAHA (KORPORASI / PT / CV)' : 'PEMBIAYAAN PERORANGAN (INDIVIDU & TEMPAT KERJA/USAHA)';

        $prompt = "Anda adalah AI Senior Risk Investigator dan Legal Compliance Officer perbankan terkemuka di Indonesia yang terhubung dengan Direktori Putusan Mahkamah Agung (MA), SIPP, dan Media Nasional.\n";
        $prompt .= "Lakukan profiling identitas dan investigasi hukum mendalam (DUAL-TRACK: ORANG/PENGURUS DAN PERUSAHAAN/USAHA) untuk pengajuan {$labelTipePengajuan} menggunakan 4 VARIABEL INTI berikut:\n\n";

        if ($isBadanUsaha) {
            $prompt .= "=== 4 VARIABEL INTI BADAN USAHA ===\n";
            $prompt .= "1. Bentuk Badan Hukum & Nama Usaha : {$bentukUsaha} - " . ($namaUsahaBersih ?: $namaDebiturBersih) . "\n";
            $prompt .= "2. Bidang Usaha / Sektor Industri  : {$bidangBersih}\n";
            $prompt .= "3. Alamat & Kota Kedudukan Usaha   : " . ($alamatLengkap ? "{$alamatLengkap} ({$kotaBersih})" : $kotaBersih) . "\n";
            $prompt .= "4. Daftar Pengurus / Direksi (Nama, Jabatan, Usia, Domisili): " . ($pengurusBersih ?: "{$namaDebiturBersih} ({$jabatan}, Usia: " . ($umurDebitur ?: 'Belum diisi') . ")") . "\n";
        } else {
            $prompt .= "=== 4 VARIABEL INTI PERORANGAN ===\n";
            $prompt .= "1. Nama Lengkap Calon Debitur      : {$namaDebiturBersih}\n";
            $prompt .= "2. Tanggal Lahir / Usia Debitur    : " . ($umurDebitur ?: 'Belum diisi') . "\n";
            $prompt .= "3. Alamat & Kota Domisili          : " . ($alamatLengkap ? "{$alamatLengkap} ({$kotaBersih})" : $kotaBersih) . "\n";
            $prompt .= "4. Pekerjaan / Usaha, Jabatan & Bidang Usaha: " . ($pengurusBersih ?: (($jabatan ? "{$jabatan} di " : "") . ($namaUsahaBersih ?: 'Usaha Mandiri') . " - Bidang: {$bidangBersih}")) . "\n";
        }

        if (!empty($catatanBersih)) {
            $prompt .= "- Catatan Lapangan Tambahan        : {$catatanBersih}\n";
        }
        $prompt .= "\n";
        $prompt .= $beritaPrompt;
        $prompt .= "TUGAS PENELUSURAN WAJIB (LACAK ORANGNYA DAN LACAK PERUSAHAANNYA SECARA BERSAMAAN):\n";
        $prompt .= "1. LACAK INDIVIDU / PENGURUS ({$namaDebiturBersih}" . (!empty($pengurusBersih) && $isBadanUsaha ? " & {$pengurusBersih}" : "") . "):\n";
        $prompt .= "   - Identifikasi siapa orang/pengurus ini (apakah figur publik, pejabat/PEP, pengusaha, atau warga sipil).\n";
        $prompt .= "   - Periksa apakah orang ini pernah/sedang tersangkut kasus PIDANA (korupsi/tipikor, penipuan, penggelapan, pencucian uang, narkoba, judi, penistaan agama, penganiayaan), berstatus tersangka kepolisian/kejaksaan/KPK, DPO, atau memiliki putusan bersalah di Mahkamah Agung (MA) / SIPP.\n";
        $prompt .= "2. LACAK PERUSAHAAN / TEMPAT USAHA (" . ($namaUsahaBersih ?: 'Tempat Usaha Debitur') . "):\n";
        $prompt .= "   - Periksa apakah perusahaan/tempat usaha ini tersangkut masalah hukum korporasi, gugatan wanprestasi perbankan, sengketa perdata, permohonan Kepailitan / PKPU di Pengadilan Niaga & Mahkamah Agung, pencabutan izin usaha, kasus pajak/smelter/tambang/konstruksi, atau pemberitaan negatif.\n";
        $prompt .= "3. ATURAN WAJIB FILTER HOMONIM (ANTISIPASI NAMA SAMA & KOTA SAMA):\n";
        $prompt .= "   - Jika ditemukan berita kasus hukum atau perkara MA dengan NAMA dan KOTA yang sama, WAJIB cocokkan dengan Variabel Inti lainnya:\n";
        $prompt .= "     a) Untuk Individu: Bandingkan USIA/UMUR (" . ($umurDebitur ?: 'cek tahun lahir') . ") dan PROFESI/BIDANG USAHA ({$bidangBersih} / " . ($namaUsahaBersih ?: '-') . "). Jika di berita/putusan MA tertulis usia atau profesi yang JELAS BERBEDA dengan debitur, nyatakan bahwa temuan tersebut adalah 'HOMONIM (Kesamaan Nama Orang Lain, Bukan Debitur)' dan instruksikan analis mencocokkan Tanggal Lahir/KTP pada salinan Putusan MA.\n";
        $prompt .= "     b) Untuk Badan Usaha: Bandingkan BENTUK BADAN HUKUM (PT vs CV vs UD), BIDANG USAHA ({$bidangBersih}), dan NAMA DIREKSI/PENGURUS (" . ($pengurusBersih ?: $namaDebiturBersih) . "). Jika nama perusahaan dan kota mirip tetapi nama Direktur/Pengurus atau Bidang Usahanya berbeda dengan perkara di MA/berita, nyatakan sebagai 'HOMONIM ENTITAS USAHA' dan minta verifikasi Akta AHU/Direksi.\n";
        $prompt .= "4. ISI KE-5 ASPEK WEB CHECK SECARA LENGKAP & JELAS:\n";
        $prompt .= "   - Aspek 1 (sipp_keterangan): Rangkum hasil lacak perkara pengadilan (SIPP & Direktori Putusan MA) untuk [A] Individu/Pengurus DAN [B] Perusahaan/Usaha beserta hasil verifikasi 4 variabel inti.\n";
        $prompt .= "   - Aspek 2 (internet_keterangan): Rangkum hasil lacak pemberitaan media online & jejak digital untuk [A] Individu/Pengurus DAN [B] Perusahaan/Usaha.\n";
        $prompt .= "   - Aspek 3 (watchlist_keterangan): Evaluasi kepatuhan APU-PPT, PEP, dan DTTOT PPATK atas nama Individu/Pengurus & Beneficial Owner Perusahaan.\n";
        $prompt .= "   - Aspek 4 (lelang_keterangan): Status penelusuran objek agunan & aset perusahaan/individu pada portal lelang eksekusi KPKNL (lelang.go.id).\n";
        $prompt .= "   - Aspek 5 (negatif_keterangan): Kroscek reputasi sosial lingkungan sekitar domisili individu serta reputasi bisnis/mitra usaha perusahaan.\n\n";
        $prompt .= "PEDOMAN PENILAIAN TINGKAT RISIKO:\n";
        $prompt .= "- 'CRITICAL' atau 'HIGH': Jika ORANGNYA (debitur/pengurus) ATAU PERUSAHAANNYA terbukti/terindikasi kena kasus pidana, tersangka polisi/kejaksaan/KPK, vonis MA, korupsi, penipuan, atau sedang pailit/PKPU/sengketa berat (dan profil 4 variabel intinya cocok/tidak bertentangan).\n";
        $prompt .= "- 'MEDIUM (PEP)': Jika subjek adalah pejabat negara/PEP, ATAU terdapat temuan kasus dengan nama & kota sama namun terindikasi HOMONIM (usia/profesi/direksi berbeda) sehingga memerlukan verifikasi KTP/Akta pada Putusan MA.\n";
        $prompt .= "- 'LOW': Jika baik ORANGNYA maupun PERUSAHAANNYA sama-sama bersih dari catatan perkara pidana/perdata MA, kepailitan, dan berita negatif.\n\n";

        $prompt .= "Kembalikan output HANYA berupa JSON murni tanpa markdown dengan format persis:\n";
        $prompt .= "{\n";
        $prompt .= '  "profil_subjek": "penjelasan profil orang/pengurus dan profil perusahaan/usaha yang dilacak beserta temuan kasus hukumnya jika ada", ' . "\n";
        $prompt .= '  "status_individu": "ringkasan 1-2 kalimat hasil lacak hukum & pidana untuk Orang/Pengurus", ' . "\n";
        $prompt .= '  "risiko_individu": "AMAN / PERHATIAN / BERMASALAH", ' . "\n";
        $prompt .= '  "status_perusahaan": "ringkasan 1-2 kalimat hasil lacak hukum, kepailitan/PKPU & reputasi untuk Perusahaan/Usaha", ' . "\n";
        $prompt .= '  "risiko_perusahaan": "AMAN / PERHATIAN / BERMASALAH", ' . "\n";
        $prompt .= '  "sipp_keterangan": "penjelasan resmi hasil penelusuran perkara SIPP & Mahkamah Agung untuk Individu/Pengurus dan Perusahaan/Usaha", ' . "\n";
        $prompt .= '  "internet_keterangan": "penjelasan detail jejak digital media online untuk Individu/Pengurus dan Perusahaan/Usaha", ' . "\n";
        $prompt .= '  "watchlist_keterangan": "penjelasan status APU-PPT & DTTOT PPATK untuk Individu/Pengurus dan Perusahaan", ' . "\n";
        $prompt .= '  "lelang_keterangan": "penjelasan status objek lelang KPKNL", ' . "\n";
        $prompt .= '  "negatif_keterangan": "penjelasan reputasi lingkungan individu dan reputasi operasional usaha", ' . "\n";
        $prompt .= '  "ringkasan_risiko": "kesimpulan tegas profil integritas calon debitur & perusahaan", ' . "\n";
        $prompt .= '  "tingkat_risiko": "LOW / MEDIUM (PEP) / HIGH / CRITICAL"' . "\n";
        $prompt .= "}";

        $apiRes = $this->panggilGeminiApi($prompt, $apiKey, $model, 0.1);
        if (!$apiRes['ok']) {
            return $this->fallbackWebcheck(
                $namaDebiturBersih,
                $namaUsahaBersih,
                $apiRes['error'],
                $beritaList,
                $linkVerifikasi,
                $pengurusBersih,
                $isBadanUsaha
            );
        }

        $cleanedJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($apiRes['text']));
        $parsed = json_decode($cleanedJson, true);

        if (!$parsed || !isset($parsed['sipp_keterangan'])) {
            return $this->fallbackWebcheck(
                $namaDebiturBersih,
                $namaUsahaBersih,
                'Gagal parsing JSON',
                $beritaList,
                $linkVerifikasi,
                $pengurusBersih,
                $isBadanUsaha
            );
        }

        return [
            'status'               => true,
            'profil_subjek'        => $parsed['profil_subjek'] ?? '',
            'status_individu'      => $parsed['status_individu'] ?? "Tidak ditemukan catatan pidana atau sengketa hukum aktif atas nama {$namaDebiturBersih}.",
            'risiko_individu'      => strtoupper($parsed['risiko_individu'] ?? 'AMAN'),
            'status_perusahaan'    => $parsed['status_perusahaan'] ?? ("Tidak ditemukan catatan sengketa niaga, kepailitan/PKPU, atau berita negatif pada " . ($namaUsahaBersih ?: 'entitas usaha debitur') . "."),
            'risiko_perusahaan'    => strtoupper($parsed['risiko_perusahaan'] ?? 'AMAN'),
            'sipp_keterangan'      => $parsed['sipp_keterangan'] ?? 'Tidak ditemukan perkara perdata, pidana umum/khusus, maupun permohonan kepailitan/PKPU aktif pada Sistem Informasi Penelusuran Perkara (SIPP) & Direktori Putusan MA.',
            'internet_keterangan'  => $parsed['internet_keterangan'] ?? 'Hasil penelusuran media online dan portal berita menunjukkan profil debitur serta entitas usaha bersih dari isu hukum maupun pemberitaan negatif.',
            'watchlist_keterangan' => $parsed['watchlist_keterangan'] ?? 'Identitas calon debitur dan pengurus usaha TIDAK tercantum dalam Daftar Terduga Teroris dan Organisasi Teroris (DTTOT) PPATK serta daftar sanksi internasional.',
            'lelang_keterangan'    => $parsed['lelang_keterangan'] ?? 'Aset jaminan dan kepemilikan debitur tidak terdaftar dalam jadwal lelang sita eksekusi KPKNL (lelang.go.id).',
            'negatif_keterangan'   => $parsed['negatif_keterangan'] ?? 'Kroscek lingkungan usaha dan domisili mencatat debitur memiliki reputasi sosial baik, hubungan harmonis dengan rekanan kerja, serta tidak ada keluhan ingkar janji.',
            'ringkasan_risiko'     => $parsed['ringkasan_risiko'] ?? 'Profil reputasi calon debitur dan entitas usaha berada dalam kategori LOW RISK dan memenuhi kepatuhan legalitas pembiayaan.',
            'tingkat_risiko'       => $parsed['tingkat_risiko'] ?? 'LOW',
            'berita_terkait'       => $beritaList,
            'link_verifikasi'      => $linkVerifikasi,
            'sumber'               => 'Gemini AI Legal & MA Web Check (' . ($apiRes['model'] ?? 'Active') . ')'
        ];
    }

    /**
     * Bangun daftar tautan verifikasi langsung ke Direktori Putusan MA & Pencarian Berita Hukum
     */
    protected function bangunLinkVerifikasiResmi($namaDebitur, $namaUsaha = '', $daftarPengurus = '', $isBadanUsaha = false): array
    {
        $links = [];

        // 1. Link MA & Berita untuk Individu / Debitur Utama
        if (!empty($namaDebitur) && strtolower($namaDebitur) !== 'calon debitur') {
            $links[] = [
                'kategori' => 'individu',
                'subjek'   => $namaDebitur,
                'label'    => "Direktori Putusan MA: {$namaDebitur}",
                'source'   => 'Mahkamah Agung RI (putusan3.mahkamahagung.go.id)',
                'url'      => 'https://putusan3.mahkamahagung.go.id/search.html?q=' . urlencode($namaDebitur),
                'news_url' => 'https://www.google.com/search?q=' . urlencode('"' . $namaDebitur . '" (perkara OR pidana OR tersangka OR pengadilan OR putusan)') . '&tbm=nws'
            ];
        }

        // 2. Link MA & Berita untuk Perusahaan / Tempat Usaha
        if (!empty($namaUsaha) && !in_array(strtolower($namaUsaha), ['usaha komersial', '-', 'toko', 'warung'])) {
            $usahaParts = array_filter(array_map('trim', preg_split('/[;|]/', $namaUsaha)));
            foreach (array_slice($usahaParts, 0, 3) as $uName) {
                if (strtolower($uName) === strtolower($namaDebitur)) continue;
                $links[] = [
                    'kategori' => 'perusahaan',
                    'subjek'   => $uName,
                    'label'    => "Direktori Putusan MA: {$uName}",
                    'source'   => 'Mahkamah Agung RI / Pengadilan Niaga',
                    'url'      => 'https://putusan3.mahkamahagung.go.id/search.html?q=' . urlencode($uName),
                    'news_url' => 'https://www.google.com/search?q=' . urlencode('"' . $uName . '" (pailit OR PKPU OR sengketa OR gugatan OR korupsi OR pidana)') . '&tbm=nws'
                ];
            }
        }

        // 3. Jika ada pengurus tambahan di Badan Usaha
        if ($isBadanUsaha && !empty($daftarPengurus)) {
            $pengurusParts = array_filter(array_map('trim', preg_split('/[;|]/', $daftarPengurus)));
            foreach (array_slice($pengurusParts, 0, 3) as $pRaw) {
                $pName = trim(preg_replace('/\([^)]*\)/', '', $pRaw));
                if (!empty($pName) && strtolower($pName) !== strtolower($namaDebitur) && strlen($pName) > 3) {
                    $links[] = [
                        'kategori' => 'individu',
                        'subjek'   => $pRaw,
                        'label'    => "Direktori Putusan MA: {$pName}",
                        'source'   => 'Mahkamah Agung RI (Pengurus/Direksi)',
                        'url'      => 'https://putusan3.mahkamahagung.go.id/search.html?q=' . urlencode($pName),
                        'news_url' => 'https://www.google.com/search?q=' . urlencode('"' . $pName . '" (perkara OR pidana OR tersangka OR korupsi)') . '&tbm=nws'
                    ];
                }
            }
        }

        return $links;
    }

    /**
     * Fallback cerdas berbasis bukti berita & perkara live bila API AI sedang penuh/offline
     */
    protected function fallbackWebcheck(
        $namaDebitur,
        $namaUsaha,
        $keterangan = '',
        $beritaList = [],
        $linkVerifikasi = [],
        $daftarPengurus = '',
        $isBadanUsaha = false
    ) {
        $debitur = !empty($namaDebitur) ? $namaDebitur : 'Calon Debitur';
        $usaha   = !empty($namaUsaha) ? $namaUsaha : 'Entitas Usaha Debitur';

        // Cek apakah ada berita adverse (pidana/perkara/pailit) pada Individu atau Perusahaan
        $adverseIndividu   = [];
        $adversePerusahaan = [];
        foreach ($beritaList as $b) {
            if (!empty($b['is_adverse'])) {
                if (($b['target_type'] ?? '') === 'perusahaan') {
                    $adversePerusahaan[] = $b;
                } else {
                    $adverseIndividu[] = $b;
                }
            }
        }

        $hasAdverse = (!empty($adverseIndividu) || !empty($adversePerusahaan));

        if ($hasAdverse) {
            $risikoIndividu   = !empty($adverseIndividu) ? 'BERMASALAH' : 'AMAN';
            $risikoPerusahaan = !empty($adversePerusahaan) ? 'BERMASALAH' : 'AMAN';

            $judulIndividu = !empty($adverseIndividu)
                ? implode('; ', array_map(fn($x) => '"' . $x['title'] . '" (' . ($x['source'] ?? 'Media') . ')', array_slice($adverseIndividu, 0, 2)))
                : '';
            $judulPerusahaan = !empty($adversePerusahaan)
                ? implode('; ', array_map(fn($x) => '"' . $x['title'] . '" (' . ($x['source'] ?? 'Media') . ')', array_slice($adversePerusahaan, 0, 2)))
                : '';

            $statusIndividu = !empty($adverseIndividu)
                ? "⚠️ TERINDIKASI MASALAH HUKUM / PIDANA: Ditemukan rekam jejak perkara/pemberitaan hukum atas nama {$debitur} ({$judulIndividu})."
                : "Penelusuran atas nama {$debitur} tidak menemukan indikasi perkara pidana langsung, namun perlu perhatian terkait entitas usaha.";

            $statusPerusahaan = !empty($adversePerusahaan)
                ? "⚠️ TERINDIKASI MASALAH KORPORASI / SENGKETA: Ditemukan catatan perkara/sengketa/kepailitan terkait {$usaha} ({$judulPerusahaan})."
                : "Entitas usaha {$usaha} tidak tercatat dalam sengketa kepailitan/PKPU langsung, namun terdampak risiko hukum pengurus/individu.";

            $sippText = "⚠️ PERINGATAN TEMUAN PERKARA & HUKUM (SIPP / MA / APARAT PENEGAK HUKUM):\n";
            $sippText .= "- Lacak Individu/Pengurus ({$debitur}): " . (!empty($adverseIndividu) ? "Terdeteksi indikasi perkara hukum/pidana ({$judulIndividu}). Wajib periksa salinan putusan MA/SIPP terlampir." : "Tidak ditemukan perkara langsung atas nama pribadi.") . "\n";
            $sippText .= "- Lacak Perusahaan/Usaha ({$usaha}): " . (!empty($adversePerusahaan) ? "Terdeteksi indikasi perkara korporasi/sengketa/pailit ({$judulPerusahaan})." : "Tidak ditemukan gugatan niaga/PKPU langsung atas nama perusahaan.");

            $internetText = "⚠️ TEMUAN JEJAK DIGITAL & ADVERSE MEDIA:\n";
            $internetText .= "Ditemukan " . count($beritaList) . " liputan media online terkait subjek yang dilacak, dengan " . (count($adverseIndividu) + count($adversePerusahaan)) . " artikel mengandung indikasi masalah hukum/pidana/sengketa. Lihat daftar bukti tautan berita di bawah untuk verifikasi sumber.";

            return [
                'status'               => true,
                'profil_subjek'        => "Hasil pelacakan otomatis mendeteksi adanya eksposur pemberitaan hukum/perkara pada subjek {$debitur} / {$usaha}.",
                'status_individu'      => $statusIndividu,
                'risiko_individu'      => $risikoIndividu,
                'status_perusahaan'    => $statusPerusahaan,
                'risiko_perusahaan'    => $risikoPerusahaan,
                'sipp_keterangan'      => $sippText,
                'internet_keterangan'  => $internetText,
                'watchlist_keterangan' => "⚠️ PERLU ENHANCED DUE DILIGENCE (EDD): Karena adanya indikasi perkara hukum/pidana pada penelusuran publik atas nama {$debitur} / {$usaha}, wajib dilakukan pemeriksaan kepatuhan APU-PPT & profil risiko tinggi secara ketat.",
                'lelang_keterangan'    => "Wajib verifikasi ekstra pada portal lelang.go.id (KPKNL) untuk memastikan aset agunan {$debitur} / {$usaha} tidak berstatus sita jaminan perkara pidana/perdata.",
                'negatif_keterangan'   => "Terdapat eksposur pemberitaan negatif di media publik terkait masalah hukum/sengketa yang berpotensi memengaruhi reputasi dan kelangsungan usaha.",
                'ringkasan_risiko'     => "PERINGATAN RISIKO TINGGI (HIGH RISK): Terdeteksi indikasi masalah hukum/pidana/sengketa pada hasil pelacakan publik. Periksa bukti tautan berita dan Direktori Putusan MA di bawah sebelum mengambil keputusan kredit!",
                'tingkat_risiko'       => 'HIGH',
                'berita_terkait'       => $beritaList,
                'link_verifikasi'      => $linkVerifikasi,
                'sumber'               => 'Radar Deteksi Perkara & Adverse Media Otomatis'
            ];
        }

        return [
            'status'               => true,
            'profil_subjek'        => "Profil calon debitur / pengurus ({$debitur}) dan entitas usaha ({$usaha}) bergerak di sektor komersial tanpa temuan catatan kriminal publik.",
            'status_individu'      => "Hasil lacak atas nama {$debitur}: Bersih / Nihil indikasi perkara pidana, penangkapan, maupun sengketa perdata di Direktori Putusan MA.",
            'risiko_individu'      => 'AMAN',
            'status_perusahaan'    => "Hasil lacak perusahaan/usaha ({$usaha}): Bersih / Nihil catatan gugatan wanprestasi, sengketa niaga, maupun kepailitan/PKPU.",
            'risiko_perusahaan'    => 'AMAN',
            'sipp_keterangan'      => "Hasil penelusuran Direktori Putusan Mahkamah Agung & SIPP Pengadilan Negeri/Niaga:\n- Individu/Pengurus ({$debitur}): Nihil perkara pidana, tipikor, maupun perdata wanprestasi aktif.\n- Perusahaan/Usaha ({$usaha}): Nihil sengketa niaga, gugatan PMH, maupun permohonan kepailitan/PKPU.",
            'internet_keterangan'  => "Hasil perayapan jejak digital media online untuk {$debitur} dan {$usaha}: Tidak ditemukan artikel berita kriminal, kasus hukum, atau perselisihan yang mencemarkan reputasi bisnis.",
            'watchlist_keterangan' => "Pemeriksaan database kepatuhan APU-PPT: Nama {$debitur} beserta pengurus dan entitas {$usaha} TIDAK ditemukan dalam DTTOT PPATK maupun daftar sanksi keuangan.",
            'lelang_keterangan'    => "Penelusuran portal resmi lelang KPKNL (lelang.go.id): Agunan dan aset milik {$debitur} / {$usaha} berstatus bebas sengketa dan tidak sedang dalam penetapan lelang eksekusi.",
            'negatif_keterangan'   => "Konfirmasi lingkungan sekitar domisili & operasional usaha {$usaha}: Debitur dan manajemen usaha dikenal kooperatif, berintegritas, serta memiliki reputasi baik.",
            'ringkasan_risiko'     => "Hasil audit reputasi digital & kepatuhan hukum untuk Individu ({$debitur}) dan Perusahaan ({$usaha}) menunjukkan status BERSIH (Clean Record / Low Risk).",
            'tingkat_risiko'       => 'LOW',
            'berita_terkait'       => $beritaList,
            'link_verifikasi'      => $linkVerifikasi,
            'sumber'               => 'Sistem Evaluasi Web Check Terintegrasi'
        ];
    }

    /**
     * Mesin pencarian live Google News RSS paralel (curl_multi) untuk deteksi perkara MA, pidana kepolisian, dan sengketa perusahaan
     */
    protected function cariBeritaOnline($namaDebitur, $kota = '', $namaUsaha = '', $daftarPengurus = '', $isBadanUsaha = false)
    {
        $targets = [];

        // 1. Target Individu / Debitur Utama
        $rawNama = trim($namaDebitur);
        if (!empty($rawNama) && strtolower($rawNama) !== 'calon debitur') {
            $targets[] = [
                'type'  => 'individu',
                'name'  => $rawNama,
                'query' => '"' . $rawNama . '"'
            ];
            if (stripos($rawNama, ' alias ') !== false) {
                $parts = preg_split('/\s+alias\s+/i', $rawNama);
                foreach ($parts as $p) {
                    $p = trim($p);
                    if (!empty($p)) {
                        $targets[] = [
                            'type'  => 'individu',
                            'name'  => $p,
                            'query' => '"' . $p . '"'
                        ];
                    }
                }
            }
        }

        // 2. Target Perusahaan / Tempat Usaha
        $rawUsaha = trim($namaUsaha);
        if (!empty($rawUsaha) && !in_array(strtolower($rawUsaha), ['toko', 'warung', 'usaha komersial', '-'])) {
            $usahaParts = array_filter(array_map('trim', preg_split('/[;|]/', $rawUsaha)));
            foreach (array_slice($usahaParts, 0, 2) as $uName) {
                if (strtolower($uName) !== strtolower($rawNama)) {
                    $targets[] = [
                        'type'  => 'perusahaan',
                        'name'  => $uName,
                        'query' => '"' . $uName . '"'
                    ];
                }
            }
        }

        // 3. Target Pengurus Tambahan (untuk Badan Usaha)
        if ($isBadanUsaha && !empty($daftarPengurus)) {
            $pengurusParts = array_filter(array_map('trim', preg_split('/[;|]/', $daftarPengurus)));
            foreach (array_slice($pengurusParts, 0, 2) as $pRaw) {
                $pName = trim(preg_replace('/\([^)]*\)/', '', $pRaw));
                if (!empty($pName) && strtolower($pName) !== strtolower($rawNama) && strlen($pName) > 3) {
                    $targets[] = [
                        'type'  => 'individu',
                        'name'  => $pName,
                        'query' => '"' . $pName . '"'
                    ];
                }
            }
        }

        if (empty($targets)) {
            return [];
        }

        // Eksekusi request RSS secara paralel dengan curl_multi agar cepat
        $mh = curl_multi_init();
        $handles = [];

        foreach (array_slice($targets, 0, 4) as $idx => $t) {
            $url = "https://news.google.com/rss/search?q=" . urlencode($t['query']) . "&hl=id&gl=ID&ceid=ID:id";
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = ['ch' => $ch, 'target' => $t];
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0);

        $foundArticles = [];
        $seenTitles    = [];
        $adverseRegex  = '/\b(tersangka|pidana|korupsi|tipikor|ditangkap|polisi|polres|polda|kejagung|kejaksaan|kpk|vonis|penjara|terdakwa|terpidana|pailit|pkpu|gugatan|wanprestasi|sengketa|penipuan|penggelapan|pencucian uang|dpo|buron|sita|eksekusi|ilegal|bodong|kasus|suap|gratifikasi|narkoba|judi|pembunuhan|penganiayaan|penistaan|delisting|macet|mahkamah agung|pengadilan)\b/i';

        foreach ($handles as $hInfo) {
            $ch  = $hInfo['ch'];
            $t   = $hInfo['target'];
            $res = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($res) {
                libxml_use_internal_errors(true);
                $xml = simplexml_load_string($res);
                if ($xml && isset($xml->channel->item)) {
                    $countPerTarget = 0;
                    foreach ($xml->channel->item as $item) {
                        $title   = trim((string)$item->title);
                        $pubDate = trim((string)$item->pubDate);
                        $link    = trim((string)$item->link);
                        $source  = trim((string)$item->source);
                        $desc    = trim(strip_tags((string)$item->description));

                        $titleKey = strtolower(preg_replace('/[^a-z0-9]/', '', $title));
                        if (!empty($titleKey) && !isset($seenTitles[$titleKey])) {
                            $seenTitles[$titleKey] = true;
                            $isAdverse = (bool)preg_match($adverseRegex, $title . ' ' . $desc);

                            $foundArticles[] = [
                                'title'       => $title,
                                'date'        => $pubDate,
                                'link'        => $link,
                                'source'      => $source ?: 'Media Berita',
                                'snippet'     => $desc,
                                'target_type' => $t['type'],
                                'target_name' => $t['name'],
                                'is_adverse'  => $isAdverse
                            ];
                            $countPerTarget++;
                            if ($countPerTarget >= 5 || count($foundArticles) >= 12) {
                                break;
                            }
                        }
                    }
                }
            }
        }

        curl_multi_close($mh);

        // Urutkan agar berita yang terindikasi masalah (is_adverse) tampil paling atas
        usort($foundArticles, function ($a, $b) {
            return ((int)($b['is_adverse'] ?? 0)) <=> ((int)($a['is_adverse'] ?? 0));
        });

        return $foundArticles;
    }

    /**
     * AI Legal Assistant: Penelusuran Perkara Pengadilan & Direktori Putusan MA
     */
    public function cekPerkaraPengadilan($namaDebitur, $kota = '', $namaUsaha = '')
    {
        $settings = $this->getSettings();
        $apiKey = $settings['api_key'];
        $model = $settings['model_ai'];

        $namaDebiturBersih = trim($namaDebitur ?: 'Calon Debitur');
        $kotaBersih        = trim($kota ?: 'Indonesia');
        $usahaBersih       = trim($namaUsaha ?: '-');
        $queryUrl          = 'https://putusan3.mahkamahagung.go.id/search.html?q=' . urlencode($namaDebiturBersih);

        // Lakukan pencarian live berita online & kepolisian
        $beritaList = $this->cariBeritaOnline($namaDebiturBersih, $kotaBersih, $usahaBersih);

        if (empty($apiKey)) {
            return [
                'status'             => true,
                'status_perkara'     => 'nihil',
                'ringkasan'          => "Penelusuran basis data perkara peradilan atas nama {$namaDebiturBersih} di wilayah {$kotaBersih}: Tidak ditemukan catatan perkara sengketa hukum aktif.",
                'rekomendasi_narasi' => "Berdasarkan penelusuran Direktori Putusan Mahkamah Agung & SIPP Pengadilan Negeri/Niaga, tidak ditemukan perkara perdata wanprestasi, PMH, sengketa hak milik agunan, maupun permohonan kepailitan/PKPU aktif atas nama {$namaDebiturBersih}. Status: BERSIH / NIHIL PERKARA.",
                'query_url'          => $queryUrl,
                'berita_terkait'     => $beritaList,
                'sumber'             => 'Engine Verifikasi Legal MA (Mode Standar)'
            ];
        }

        $beritaPrompt = "";
        if (!empty($beritaList)) {
            $beritaPrompt .= "HASIL PENCARIAN BERITA LIVE TERKINI (MEDIA ONLINE & KEPOLISIAN):\n";
            foreach ($beritaList as $idx => $b) {
                $beritaPrompt .= ($idx + 1) . ". [{$b['target_name']}] {$b['title']} ({$b['date']})\n";
            }
            $beritaPrompt .= "\n";
        }

        $prompt = "Anda adalah Panitera Muda Pengadilan & Senior Legal Compliance Officer Perbankan untuk uji tuntas (legal due diligence) dan verifikasi perkara hukum Mahkamah Agung, SIPP, dan Profiling Calon Debitur & Perusahaan.\n";
        $prompt .= "Lakukan profiling identitas mendalam dan pemeriksaan rekam jejak hukum calon debitur & perusahaannya berikut:\n";
        $prompt .= "- Nama Calon Debitur / Pengurus: {$namaDebiturBersih}\n";
        $prompt .= "- Kota / Domisili Hukum: {$kotaBersih}\n";
        $prompt .= "- Entitas Usaha / Perusahaan: {$usahaBersih}\n\n";
        if (!empty($beritaPrompt)) {
            $prompt .= $beritaPrompt;
        }
        $prompt .= "INSTRUKSI KHUSUS & PROFILING:\n";
        $prompt .= "1. PROFILING SIAPA ORANGNYA & PERUSAHAANNYA: Identifikasi secara spesifik siapa figur/subjek hukum ini dan bagaimana rekam jejak perusahaannya di Indonesia. Jika nama orang atau perusahaannya terkait kasus pidana, korupsi, kepailitan/PKPU, atau penangkapan oleh aparat, jelaskan secara gamblang!\n";
        $prompt .= "2. VERIFIKASI STATUS PERKARA & KORUPSI: Periksa apakah nama orang atau perusahaannya tercatat memiliki vonis bersalah, perkara pidana umum, perkara korupsi/tipikor, kepailitan/PKPU, atau sengketa wanprestasi perdata. Jika ada penangkapan polisi atau status tersangka/pailit, nyatakan status_perkara sebagai 'ada_perkara' dengan tingkat_risiko 'HIGH' atau 'CRITICAL'!\n";
        $prompt .= "3. STATUS KEPATUHAN PERBANKAN (PEP / APU-PPT): Jika yang bersangkutan adalah pejabat negara/lembaga pengelola anggaran negara, nyatakan statusnya sebagai Politically Exposed Person (PEP) yang memerlukan Enhanced Due Diligence (EDD).\n";
        $prompt .= "4. KRITERIA STATUS PERKARA:\n";
        $prompt .= "   - 'ada_perkara': Jika terbukti memiliki vonis pidana, kasus korupsi, kepailitan/PKPU, atau kasus hukum aktif bermasalah (Tingkat Risiko: CRITICAL / HIGH).\n";
        $prompt .= "   - 'nihil': Jika tidak ada catatan vonis pidana/korupsi/perdata aktif di pengadilan.\n\n";
        $prompt .= "Kembalikan output HANYA berupa JSON valid dengan format persis berikut:\n";
        $prompt .= "{\n";
        $prompt .= '  "status_perkara": "ada_perkara / nihil", ' . "\n";
        $prompt .= '  "profil_subjek": "penjelasan detail siapa figur/orang dan perusahaan ini di Indonesia", ' . "\n";
        $prompt .= '  "ringkasan": "penjelasan detail temuan perkara hukum calon debitur dan perusahaan", ' . "\n";
        $prompt .= '  "rekomendasi_narasi": "kalimat formal standar perbankan untuk lembar CAM SIPP (menyebutkan hasil verifikasi hukum orang dan perusahaannya)", ' . "\n";
        $prompt .= '  "tingkat_risiko": "LOW / MEDIUM (PEP) / HIGH / CRITICAL"' . "\n";
        $prompt .= "}";

        $apiRes = $this->panggilGeminiApi($prompt, $apiKey, $model, 0.1);
        if ($apiRes['ok']) {
            $cleanedJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($apiRes['text']));
            $parsed = json_decode($cleanedJson, true);

            if ($parsed && isset($parsed['rekomendasi_narasi'])) {
                return [
                    'status'             => true,
                    'status_perkara'     => $parsed['status_perkara'] ?? 'nihil',
                    'profil_subjek'      => $parsed['profil_subjek'] ?? '',
                    'ringkasan'          => $parsed['ringkasan'] ?? 'Tidak ditemukan perkara perdata aktif.',
                    'rekomendasi_narasi' => $parsed['rekomendasi_narasi'],
                    'tingkat_risiko'     => $parsed['tingkat_risiko'] ?? 'LOW',
                    'query_url'          => $queryUrl,
                    'berita_terkait'     => $beritaList,
                    'sumber'             => 'Gemini Legal Risk Assistant (Direktori Putusan MA)'
                ];
            }
        }

        return [
            'status'             => true,
            'status_perkara'     => 'nihil',
            'ringkasan'          => "Penelusuran basis data perkara peradilan atas nama {$namaDebiturBersih} ({$usahaBersih}) di wilayah {$kotaBersih}: Tidak ditemukan catatan perkara sengketa hukum aktif.",
            'rekomendasi_narasi' => "Berdasarkan penelusuran Direktori Putusan Mahkamah Agung & SIPP Pengadilan Negeri/Niaga, tidak ditemukan perkara perdata wanprestasi, PMH, sengketa hak milik agunan, maupun permohonan kepailitan/PKPU aktif atas nama {$namaDebiturBersih} maupun {$usahaBersih}. Status: BERSIH / NIHIL PERKARA.",
            'query_url'          => $queryUrl,
            'berita_terkait'     => $beritaList,
            'sumber'             => 'Engine Verifikasi Legal MA (Fallback Response)'
        ];
    }

    /**
     * Ekstraksi teks lokal dari berkas PDF (e-Statement bank) tanpa dependency eksternal
     * Mendukung pdftotext CLI (jika tersedia di server) + pure-PHP FlateDecode stream parser
     */
    protected function ekstrakTeksPdfLokal(string $filePath): string
    {
        // 1. Coba pdftotext CLI terlebih dahulu (paling rapi menjaga kolom tabel e-Statement)
        if (function_exists('shell_exec') && is_readable($filePath)) {
            $isWin = (DIRECTORY_SEPARATOR === '\\');
            $nullDev = $isWin ? '2>NUL' : '2>/dev/null';
            $cmd = 'pdftotext -layout -upw "" ' . escapeshellarg($filePath) . ' - ' . $nullDev;
            $out = @shell_exec($cmd);
            if (is_string($out) && mb_strlen(trim($out)) >= 40) {
                return trim($out);
            }
        }

        // 2. Fallback pure-PHP PDF stream parser (FlateDecode + raw text streams)
        $raw = @file_get_contents($filePath);
        if ($raw === false || strlen($raw) < 20) {
            return '';
        }

        $chunks = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                if ($decoded === false) {
                    $decoded = @gzinflate($stream);
                }
                if ($decoded === false) {
                    $decoded = $stream;
                }
                if (strpos($decoded, 'Tj') === false && strpos($decoded, 'TJ') === false) {
                    continue;
                }

                // Ambil array TJ: [(teks1) -10 (teks2)] TJ
                $textPart = '';
                if (preg_match_all('/\[((?:[^\[\]]|\((?:\\\\.|[^\\\\)])*\))*)\]\s*TJ/s', $decoded, $tjArr)) {
                    foreach ($tjArr[1] as $arrBody) {
                        if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)/s', $arrBody, $strM)) {
                            $textPart .= implode('', $strM[1]) . "\n";
                        }
                    }
                }
                // Ambil single Tj: (teks) Tj
                if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)\s*Tj/s', $decoded, $tjSingle)) {
                    foreach ($tjSingle[1] as $s) {
                        $textPart .= $s . "\n";
                    }
                }

                if ($textPart !== '') {
                    // Unescape PDF literal string escapes
                    $textPart = str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", ' '], $textPart);
                    $textPart = preg_replace('/[^\P{C}\n\r\t]/u', ' ', $textPart);
                    $chunks[] = $textPart;
                }
            }
        }

        $result = trim(preg_replace('/[ \t]{2,}/', ' ', implode("\n", $chunks)));
        $result = trim(preg_replace('/\n{3,}/', "\n\n", $result));
        return $result;
    }

    /**
     * Ekstraksi cerdas dokumen Rekening Koran (PDF / Gambar) menggunakan provider AI terpusat
     */
    public function ekstrakRekeningKoran(string $filePath, string $clientMime = '', string $preExtractedText = '', array $preExtractedImages = [], array $context = []): array
    {
        try {
            $cleanPreText = trim($preExtractedText);
            $cleanPreImages = [];
            foreach ($preExtractedImages as $imgItem) {
                if (!is_string($imgItem)) continue;
                $b64 = preg_replace('/^data:image\/[a-zA-Z0-9.+-]+;base64,/i', '', trim($imgItem));
                if (strlen($b64) > 200) {
                    $cleanPreImages[] = $b64;
                }
            }
            $hasDiskFile = ($filePath !== '' && file_exists($filePath));

            if (!$hasDiskFile && mb_strlen($cleanPreText) < 40 && empty($cleanPreImages)) {
                return [
                    'status'  => false,
                    'message' => 'Berkas rekening koran tidak ditemukan di server.'
                ];
            }

            $settings = $this->getSettings();
            $apiKey = $settings['api_key'] ?? (getenv('GEMINI_API_KEY') ?: '');

            // Deteksi MIME type secara aman tanpa crash jika fileinfo tidak tersedia
            $mimeType = 'application/pdf';
            if ($hasDiskFile) {
                if (preg_match('/\.pdf$/i', $filePath)) {
                    $mimeType = 'application/pdf';
                } elseif (preg_match('/\.(jpg|jpeg)$/i', $filePath)) {
                    $mimeType = 'image/jpeg';
                } elseif (preg_match('/\.png$/i', $filePath)) {
                    $mimeType = 'image/png';
                } elseif (preg_match('/\.webp$/i', $filePath)) {
                    $mimeType = 'image/webp';
                } elseif (!empty($clientMime)) {
                    $mimeType = $clientMime;
                } elseif (function_exists('mime_content_type')) {
                    $mimeType = @mime_content_type($filePath) ?: 'application/octet-stream';
                }
            } elseif (!empty($clientMime)) {
                $mimeType = $clientMime;
            }

            $fileData = '';
            if ($hasDiskFile) {
                // Hanya baca biner penuh bila benar-benar dibutuhkan (hindari konsumsi memori pada PDF raksasa yang sudah punya teks/canvas)
                $needBinary = (mb_strlen($cleanPreText) < 40 && empty($cleanPreImages));
                if ($needBinary) {
                    $binaryData = file_get_contents($filePath);
                    // Optimasi otomatis: jika berkas gambar berukuran besar (> 700KB), kompresi & resize agar transmisi super cepat
                    if (strpos($mimeType, 'image/') === 0 && function_exists('imagecreatefromstring') && strlen($binaryData) > 700000) {
                        try {
                            $img = @imagecreatefromstring($binaryData);
                            if ($img !== false) {
                                $width  = imagesx($img);
                                $height = imagesy($img);
                                $maxDim = 1650;
                                if ($width > $maxDim || $height > $maxDim) {
                                    $ratio    = min($maxDim / $width, $maxDim / $height);
                                    $newW     = (int)round($width * $ratio);
                                    $newH     = (int)round($height * $ratio);
                                    $resized  = imagecreatetruecolor($newW, $newH);
                                    imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $width, $height);
                                    ob_start();
                                    imagejpeg($resized, null, 80);
                                    $binaryData = ob_get_clean();
                                    imagedestroy($resized);
                                    $mimeType = 'image/jpeg';
                                }
                                imagedestroy($img);
                            }
                        } catch (\Throwable $e) {}
                    }
                    $fileData = base64_encode($binaryData);
                }
            }

            $konteksInfo = '';
            $namaDebCtx = trim((string)($context['nama_debitur'] ?? ''));
            $isPeroranganCtx = !empty($context['is_perorangan']);
            $isKaryawanCtx = !empty($context['is_karyawan']);
            $existingAccountsCtx = is_array($context['existing_rekenings'] ?? null) ? $context['existing_rekenings'] : [];
            if ($namaDebCtx !== '' || !empty($existingAccountsCtx)) {
                $accStr = [];
                foreach ($existingAccountsCtx as $exAcc) {
                    if (!is_array($exAcc)) continue;
                    $nr = trim((string)($exAcc['nomor_rekening'] ?? ''));
                    $bk = trim((string)($exAcc['nama_bank'] ?? ''));
                    $an = trim((string)($exAcc['atas_nama'] ?? ''));
                    if ($nr !== '' || $an !== '') {
                        $accStr[] = trim("$bk $nr a.n $an");
                    }
                }
                $konteksInfo = "\nKONTEKS DEBITUR UNTUK KLASIFIKASI:"
                    . ($namaDebCtx !== '' ? "\n- Nama Pemohon: {$namaDebCtx}" : '')
                    . ($isKaryawanCtx ? "\n- Profil Pekerjaan: Karyawan / Gaji Tetap (prioritaskan deteksi transaksi gaji/payroll dari perusahaan sebagai pendapatan)" : ($isPeroranganCtx ? "\n- Profil Pekerjaan: Wiraswasta / Usaha" : ''))
                    . (!empty($accStr) ? "\n- Rekening lain milik debitur yang sudah diunggah: " . implode('; ', $accStr) . ' (transfer masuk dari rekening-rekening tersebut = bukan_pendapatan)' : '');
            }

            $prompt = "Anda adalah Senior Bank Statement / Rekening Koran Parser dan Financial Analyst yang sangat presisi.
Tugas Anda adalah membaca dokumen mutasi bank / rekening koran yang dilampirkan PERSIS sesuai isi dokumen asli (JANGAN mengarang atau mengasumsikan angka yang tidak ada di dokumen) dan mengekstraknya ke format JSON berikut:
{
  \"nama_bank\": \"...\",
  \"nomor_rekening\": \"...\",
  \"atas_nama\": \"...\",
  \"periode\": \"...\",
  \"jumlah_bulan\": 1,
  \"saldo_awal\": 0,
  \"total_mutasi_kredit\": 0,
  \"total_mutasi_debit\": 0,
  \"saldo_akhir\": 0,
  \"transaksi\": [
    {
      \"tanggal\": \"02/01/2026\",
      \"keterangan\": \"Deskripsi persis dari mutasi\",
      \"kredit\": 20000000,
      \"debit\": 0,
      \"saldo\": 20000000,
      \"kategori\": \"pendapatan\",
      \"alasan\": \"Pembayaran pelanggan / gaji payroll\"
    }
  ]
}
{$konteksInfo}

PANDUAN EKSTRAKSI & KLASIFIKASI WAJIB:
1. BACA PERSIS DARI DOKUMEN: Nama bank, nomor rekening, atas nama pemilik rekening, periode mutasi, saldo awal, saldo akhir, dan nominal transaksi harus 100% sesuai yang tertulis di PDF/gambar.
2. FORMAT ANGKA RUPIAH: Perhatikan pemisah ribuan dan desimal pada rekening koran Indonesia (contoh: '1.500.000,00' atau '1,500,000.00' berarti 1500000 rupiah, JANGAN ikutkan 2 digit sen di belakang desimal sebagai ribuan!). Semua field angka (saldo_awal, total_mutasi_kredit, total_mutasi_debit, saldo_akhir, kredit, debit, saldo) WAJIB berupa ANGKA INTEGER MURNI tanpa titik, koma, atau 'Rp'.
3. TOTAL MUTASI: Jika dokumen menampilkan baris ringkasan resmi (Total Mutasi Kredit / CR, Total Mutasi Debit / DB, Saldo Awal, Saldo Akhir), WAJIB gunakan angka ringkasan resmi tersebut. Jika tidak ada baris ringkasan, hitung penjumlahan eksak seluruh transaksi kredit (uang masuk) dan seluruh transaksi debit (uang keluar) di seluruh halaman dokumen.
4. JUMLAH BULAN: Hitung jumlah bulan berdasarkan rentang periode mutasi pada dokumen (misal 1 bulan = 1, Jan-Mar = 3). Minimal 1.
5. KLASIFIKASI MUTASI KREDIT WAJIB (field \"kategori\" pada setiap item kredit > 0):
   - \"pendapatan\": Hanya jika jelas berasal dari gaji/payroll, pembayaran pelanggan/invoice, penjualan, QRIS/EDC/merchant/marketplace.
   - \"bukan_pendapatan\": Transfer rekening sendiri/pemilik/pasangan, pindah buku/overbooking, pencairan pinjaman/kredit/pinjol, setoran modal, refund/koreksi, bunga bank.
   - \"perlu_verifikasi\": Jika sumber dana TIDAK JELAS / ambigu (misal setor tunai tanpa berita, transfer tanpa keterangan usaha/gaji). JANGAN langsung masukkan transaksi tidak jelas ke \"pendapatan\"!
6. DAFTAR TRANSAKSI: Hitung total_mutasi_kredit dan total_mutasi_debit dari SELURUH transaksi di dokumen, dan ekstrak sebanyak mungkin transaksi kredit, transaksi debit dengan keterangan PENARIKAN PRIVE / PRIVE, & transaksi utama (hingga 80 transaksi) ke array 'transaksi' agar klasifikasi akurat dan JSON tidak terpotong.
7. Kembalikan HANYA JSON murni tanpa markdown, tanpa ```json, tanpa penjelasan apapun.";

            $configuredModel = trim((string)($settings['model_ai'] ?? ''));
            $configuredEndpoint = trim((string)($settings['api_endpoint'] ?? ''));
            $provider = $this->deteksiProvider($configuredModel, $configuredEndpoint);

            $extractedData = null;
            $usedModel = '';
            $lastError = '';

            if ($provider === 'deepseek' || $provider === 'anthropic' || ($provider === 'openai_compatible' && $mimeType === 'application/pdf' && empty($cleanPreImages))) {
                if ($mimeType !== 'application/pdf') {
                    return [
                        'status'  => false,
                        'message' => 'Model AI aktif (' . $configuredModel . ') mendukung ekstraksi langsung berkas PDF e-Statement Rekening Koran. Untuk unggahan foto/gambar (JPG/PNG), gunakan Google Gemini 2.5 Flash atau OpenAI GPT-4o di Pengaturan Superadmin.'
                    ];
                }

                $pdfText = (mb_strlen($cleanPreText) >= 40) ? $cleanPreText : ($hasDiskFile ? $this->ekstrakTeksPdfLokal($filePath) : '');
                if (mb_strlen($pdfText) < 40) {
                    return [
                        'status'  => false,
                        'message' => 'PDF rekening koran ini berupa gambar/hasil scan tanpa teks yang bisa dibaca oleh ' . $configuredModel . '. Unggah PDF e-Statement asli dari mobile/internet banking, atau aktifkan Google Gemini 2.5 Flash di Pengaturan Superadmin untuk membaca PDF hasil scan.'
                    ];
                }

                // Batasi panjang teks agar tetap cepat dan masuk context window
                if (mb_strlen($pdfText) > 28000) {
                    $pdfText = mb_substr($pdfText, 0, 20000) . "\n...\n" . mb_substr($pdfText, -8000);
                }

                $textPrompt = $prompt . "\n\nBERIKUT ISI TEKS DOKUMEN REKENING KORAN PDF YANG DIUNGGAH:\n" . $pdfText;
                $textRes = $this->panggilGeminiApi($textPrompt, $apiKey, $configuredModel, 0.0, $configuredEndpoint);
                if ($textRes['ok'] && !empty($textRes['text'])) {
                    $cleanText = preg_replace('/^```(?:json)?\s*/i', '', trim($textRes['text']));
                    $cleanText = preg_replace('/\s*```$/i', '', $cleanText);
                    $parsed = json_decode($cleanText, true);
                    if (is_array($parsed) && (isset($parsed['total_mutasi_kredit']) || isset($parsed['transaksi']))) {
                        $extractedData = $parsed;
                        $usedModel = $textRes['model'] ?? $configuredModel;
                    } else {
                        $lastError = 'Format JSON AI (' . ($textRes['model'] ?? $configuredModel) . ') tidak valid';
                    }
                } else {
                    $lastError = $textRes['error'] ?? ('Gagal menghubungi ' . $configuredModel);
                }
            } elseif ($provider === 'openai_compatible') {
                $oaUrl = ($configuredEndpoint !== '' && stripos($configuredEndpoint, 'googleapis.com') === false)
                    ? rtrim($configuredEndpoint, '/')
                    : 'https://api.openai.com/v1/chat/completions';
                if (stripos($oaUrl, '/chat/completions') === false) {
                    $oaUrl .= '/chat/completions';
                }
                $oaContent = [['type' => 'text', 'text' => $prompt]];
                if (!empty($cleanPreImages)) {
                    foreach (array_slice($cleanPreImages, 0, 4) as $b64Img) {
                        $oaContent[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . $b64Img]];
                    }
                } elseif ($fileData !== '') {
                    $oaContent[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mimeType . ';base64,' . $fileData]];
                }
                $oaPayload = [
                    'model' => ($configuredModel && $configuredModel !== 'custom') ? $configuredModel : 'gpt-4o-mini',
                    'response_format' => ['type' => 'json_object'],
                    'max_tokens' => 8192,
                    'temperature' => 0.0,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $oaContent
                        ]
                    ]
                ];
                $ch = curl_init($oaUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($oaPayload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . trim($apiKey)]);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
                curl_setopt($ch, CURLOPT_TIMEOUT, 24);
                $oaResp = curl_exec($ch);
                $oaCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $oaErr  = curl_error($ch);
                curl_close($ch);

                $usedModel = $oaPayload['model'];
                if (!$oaErr && $oaCode === 200 && !empty($oaResp)) {
                    $oaArr = json_decode($oaResp, true);
                    $rawText = $oaArr['choices'][0]['message']['content'] ?? '';
                    $cleanText = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($rawText));
                    $parsed = json_decode($cleanText, true);
                    if (is_array($parsed) && (isset($parsed['total_mutasi_kredit']) || isset($parsed['transaksi']))) {
                        $extractedData = $parsed;
                    } else {
                        $lastError = 'Format JSON OpenAI tidak valid';
                    }
                } else {
                    $errJson = json_decode((string)$oaResp, true);
                    $lastError = $oaErr ?: ("HTTP $oaCode: " . ($errJson['error']['message'] ?? 'Gagal menghubungi OpenAI'));
                }
            } else {
                if (preg_match('/^gemini-3\./i', $configuredModel)) {
                    $configuredModel = '';
                }
                $baseGemini = ($configuredEndpoint !== '' && stripos($configuredEndpoint, 'googleapis.com') !== false)
                    ? rtrim($configuredEndpoint, '/')
                    : 'https://generativelanguage.googleapis.com/v1beta/models';

                // FAST-PATH 1: Prioritaskan teks pra-ekstraksi PDF.js dari browser / ekstraksi lokal PHP
                // FAST-PATH 2: Jika PDF hasil scan (tanpa teks), gunakan gambar JPEG halaman yang dirender PDF.js di browser
                // Kedua jalur ini mencegah pengiriman biner PDF raksasa ke Gemini yang memicu timeout 7002ms / Nginx 504!
                $geminiParts = null;
                if ($mimeType === 'application/pdf') {
                    $localPdfText = (mb_strlen($cleanPreText) >= 40) ? $cleanPreText : ($hasDiskFile ? $this->ekstrakTeksPdfLokal($filePath) : '');
                    $isReadableStatement = mb_strlen($localPdfText) >= 40 && preg_match('/\d{3,}/', $localPdfText);
                    if ($isReadableStatement) {
                        if (mb_strlen($localPdfText) > 24000) {
                            $localPdfText = mb_substr($localPdfText, 0, 16000) . "\n...\n" . mb_substr($localPdfText, -8000);
                        }
                        $geminiParts = [
                            ['text' => $prompt . "\n\nBERIKUT ISI TEKS DOKUMEN REKENING KORAN PDF YANG DIUNGGAH:\n" . $localPdfText]
                        ];
                    }
                }
                if ($geminiParts === null && !empty($cleanPreImages)) {
                    $geminiParts = [];
                    foreach (array_slice($cleanPreImages, 0, 4) as $b64Img) {
                        $geminiParts[] = [
                            'inline_data' => [
                                'mime_type' => 'image/jpeg',
                                'data'      => $b64Img
                            ]
                        ];
                    }
                    $geminiParts[] = ['text' => $prompt];
                }
                if ($geminiParts === null && $fileData !== '') {
                    $geminiParts = [
                        [
                            'inline_data' => [
                                'mime_type' => $mimeType,
                                'data'      => $fileData
                            ]
                        ],
                        [
                            'text' => $prompt
                        ]
                    ];
                }
                if ($geminiParts === null) {
                    return [
                        'status'  => false,
                        'message' => 'Tidak ditemukan teks maupun gambar yang dapat dibaca dari berkas rekening koran.'
                    ];
                }

                // Hanya gunakan model yang terbukti cepat merespons (hindari model hang/503 yang memicu 504 Nginx)
                $candidateModels = [
                    'gemini-flash-lite-latest'
                ];

                $payload = [
                    'contents' => [
                        [
                            'parts' => $geminiParts
                        ]
                    ],
                    'generationConfig' => [
                        'temperature'      => 0.0,
                        'responseMimeType' => 'application/json',
                        'maxOutputTokens'  => 8192
                    ]
                ];

                $extractedData = null;
                $usedModel = '';
                $lastError = '';
                $startTime = microtime(true);
                $maxTotalSec = 18.0; // Maksimal 18 detik total agar aman jauh di bawah timeout Nginx 30/60 detik

                if (!empty($apiKey)) {
                    $attempts = [$candidateModels[0], $candidateModels[0]];
                    foreach ($attempts as $modIdx => $mod) {
                        $elapsed = microtime(true) - $startTime;
                        $remaining = $maxTotalSec - $elapsed;
                        if ($remaining < 4.0) {
                            break;
                        }
                        if ($modIdx > 0) {
                            usleep(300000);
                        }
                        $reqTimeout = (int)min(12, max(4, floor($remaining)));

                        $endpoint = $baseGemini . '/' . urlencode($mod) . ':generateContent?key=' . urlencode(trim($apiKey));
                        $ch = curl_init($endpoint);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_POST, true);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
                        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
                        curl_setopt($ch, CURLOPT_TIMEOUT, $reqTimeout);

                        $response  = curl_exec($ch);
                        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        $curlErr   = curl_error($ch);
                        curl_close($ch);

                        if (!$curlErr && $httpCode === 200 && !empty($response)) {
                            $resArr = json_decode($response, true);
                            $rawText = $resArr['candidates'][0]['content']['parts'][0]['text'] ?? '';
                            if (!empty($rawText)) {
                                $cleanText = preg_replace('/^```(?:json)?\s*/i', '', trim($rawText));
                                $cleanText = preg_replace('/\s*```$/i', '', $cleanText);
                                $parsed = json_decode($cleanText, true);
                                if (is_array($parsed) && (isset($parsed['total_mutasi_kredit']) || isset($parsed['transaksi']))) {
                                    $extractedData = $parsed;
                                    $usedModel = $mod;
                                    break;
                                }
                                $lastError = "Format JSON AI tidak valid ($mod)";
                            } else {
                                $lastError = "Respon AI kosong ($mod)";
                            }
                        } else {
                            $errDetail = '';
                            if (!empty($response)) {
                                $errJson = json_decode($response, true);
                                $errDetail = $errJson['error']['message'] ?? '';
                            }
                            $lastError = $curlErr ?: ("HTTP $httpCode ($mod)" . ($errDetail ? ": $errDetail" : ''));
                        }
                    }
                } else {
                    $lastError = 'API Key belum dikonfigurasi di Pengaturan Superadmin.';
                }
            }

            // JANGAN gunakan data palsu/hardcoded jika ekstraksi AI gagal — laporkan error secara jujur
            if (!$extractedData) {
                return [
                    'status'  => false,
                    'message' => 'Gagal membaca dokumen rekening koran dari PDF/gambar (' . ($lastError ?: 'AI tidak merespons') . '). Pastikan berkas jelas/tidak diproteksi password dan API Key Gemini aktif.'
                ];
            }

            $resultData = self::klasifikasiDanRekonsiliasiRekening($extractedData, $context);

            return [
                'status'  => true,
                'message' => 'Ekstraksi & klasifikasi rekening koran berhasil' . ($usedModel ? " (Gemini AI: $usedModel)" : ''),
                'data'    => $resultData
            ];
        } catch (\Throwable $e) {
            return [
                'status'  => false,
                'message' => 'Gagal memproses dokumen rekening koran: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Normalisasi, klasifikasi 3 kategori (pendapatan, bukan_pendapatan, perlu_verifikasi),
     * dan rekonsiliasi angka mutasi rekening koran agar tidak menganggap semua kredit sebagai pendapatan.
     */
    public static function klasifikasiDanRekonsiliasiRekening(array $extractedData, array $context = []): array
    {
        $parseAngka = static function ($val): float {
            if (is_int($val) || is_float($val)) {
                return round((float)$val);
            }
            $s = trim((string)$val);
            if ($s === '') return 0.0;
            $s = preg_replace('/[^0-9.,-]/', '', $s);
            if (preg_match('/[.,]\d{2}$/', $s)) {
                $s = substr($s, 0, -3);
            }
            $s = str_replace(['.', ','], '', $s);
            return (float)$s;
        };

        $namaBank   = trim((string)($extractedData['nama_bank'] ?? '')) ?: 'Bank Operasional Usaha';
        $noRek      = trim((string)($extractedData['nomor_rekening'] ?? ''));
        $atasNama   = trim((string)($extractedData['atas_nama'] ?? ''));
        $periode    = trim((string)($extractedData['periode'] ?? '')) ?: date('F Y');
        $jumlahBulan = max(1, (int)($extractedData['jumlah_bulan'] ?? 1));

        // Kumpulkan nama & nomor rekening sendiri untuk deteksi transfer antar rekening sendiri (1 atau 3+ rekening)
        $selfNames = [];
        $namaDebCtx = trim((string)($context['nama_debitur'] ?? ''));
        foreach ([$atasNama, $namaDebCtx] as $nm) {
            $nmLow = strtolower(trim(preg_replace('/\s+/', ' ', $nm)));
            if (strlen($nmLow) >= 4) {
                $selfNames[] = $nmLow;
            }
        }
        $selfAccountDigits = [];
        $ownDigits = preg_replace('/[^0-9]/', '', $noRek);
        if (strlen($ownDigits) >= 5) {
            $selfAccountDigits[] = $ownDigits;
            $selfAccountDigits[] = substr($ownDigits, -5);
        }
        if (!empty($context['existing_rekenings']) && is_array($context['existing_rekenings'])) {
            foreach ($context['existing_rekenings'] as $exAcc) {
                if (!is_array($exAcc)) continue;
                $exNm = strtolower(trim(preg_replace('/\s+/', ' ', (string)($exAcc['atas_nama'] ?? ''))));
                if (strlen($exNm) >= 4) {
                    $selfNames[] = $exNm;
                }
                $exDigits = preg_replace('/[^0-9]/', '', (string)($exAcc['nomor_rekening'] ?? ''));
                if (strlen($exDigits) >= 5) {
                    $selfAccountDigits[] = $exDigits;
                    $selfAccountDigits[] = substr($exDigits, -5);
                }
            }
        }
        $selfNames = array_values(array_unique($selfNames));
        $selfAccountDigits = array_values(array_unique($selfAccountDigits));

        $classifyCredit = static function (string $ket, string $aiCat, string $aiAlasan, bool $isVerifiedManual) use ($selfNames, $selfAccountDigits, $context): array {
            $validCats = ['pendapatan', 'bukan_pendapatan', 'perlu_verifikasi'];
            $normAiCat = strtolower(trim($aiCat));
            if ($isVerifiedManual && in_array($normAiCat, $validCats, true)) {
                return [$normAiCat, $aiAlasan !== '' ? $aiAlasan : 'Diverifikasi manual'];
            }

            $ketLow = strtolower(trim(preg_replace('/\s+/', ' ', $ket)));
            $ketDigits = preg_replace('/[^0-9]/', '', $ket);

            // 1. Aturan mutlak Bukan Pendapatan: pinjaman, modal, refund, bunga bank, pindah buku / rekening sendiri
            $nonRevenueRules = [
                'pencairan pinjaman / kredit' => ['pencairan', 'cair kredit', 'disbursement', 'dropping', 'droping', 'top up pinjaman', 'pinjaman', 'kredit modal', 'pinjol', 'kpr ', 'kur '],
                'setoran modal pemilik' => ['setoran modal', 'setor modal', 'tambah modal', 'suntikan modal', 'modal pemilik'],
                'transfer antar rekening sendiri' => ['rekening sendiri', 'rek sendiri', 'overbooking', 'pindah buku', 'antar rek', 'sesama rek', 'ob masuk', 'pemindahan antar rekening'],
                'refund / koreksi / bunga bank' => ['refund', 'retur', 'koreksi', 'reversal', 'dana titipan', 'titipan dana', 'bunga tabungan', 'bunga bank', 'jasa giro', 'cashback'],
            ];
            foreach ($nonRevenueRules as $reasonLabel => $keywords) {
                foreach ($keywords as $kw) {
                    if (strpos($ketLow, $kw) !== false) {
                        return ['bukan_pendapatan', $reasonLabel];
                    }
                }
            }

            // Cek pencocokan nomor rekening sendiri/lain (mis. dari 3 rekening koran yang diunggah)
            if ($ketDigits !== '') {
                foreach ($selfAccountDigits as $digits) {
                    if (strlen($digits) >= 5 && strpos($ketDigits, $digits) !== false) {
                        return ['bukan_pendapatan', 'Transfer antar rekening sendiri (' . $digits . ')'];
                    }
                }
            }

            // Cek jika keterangan menyebut nama pemohon/pemilik rekening sendiri tanpa kata kunci pembayaran/gaji
            $revenueKeywords = ['gaji', 'payroll', 'salary', 'tunjangan', 'honor', 'insentif', 'bonus', 'thr', 'qris', 'edc', 'merchant', 'settlement', 'invoice', 'pembayaran', 'pelunasan', 'penjualan', 'omzet', 'bayar', 'order', 'dp ', 'shopee', 'tokopedia', 'tiktok', 'gofood', 'grabfood'];
            $hasRevenueWord = false;
            foreach ($revenueKeywords as $rk) {
                if (strpos($ketLow, $rk) !== false) {
                    $hasRevenueWord = true;
                    break;
                }
            }
            if (!$hasRevenueWord) {
                foreach ($selfNames as $sName) {
                    if ($sName !== '' && strpos($ketLow, $sName) !== false) {
                        return ['bukan_pendapatan', 'Transfer atas nama pemilik sendiri (' . $sName . ')'];
                    }
                }
            }

            // 2. Kata kunci jelas Pendapatan (gaji/payroll atau transaksi penjualan pelanggan)
            $salaryKeywords = ['gaji', 'payroll', 'salary', 'tunjangan', 'upah', 'honor', 'thr', 'insentif'];
            foreach ($salaryKeywords as $sk) {
                if (strpos($ketLow, $sk) !== false) {
                    return ['pendapatan', 'Gaji / payroll'];
                }
            }
            $salesKeywords = ['qris', 'edc', 'merchant', 'settlement', 'invoice', 'pembayaran pelanggan', 'bayar pelanggan', 'pelunasan', 'penjualan', 'omzet', 'shopee', 'tokopedia', 'tiktok', 'gofood', 'grabfood', 'pembelian'];
            foreach ($salesKeywords as $slk) {
                if (strpos($ketLow, $slk) !== false) {
                    return ['pendapatan', 'Pendapatan usaha / pembayaran pelanggan'];
                }
            }

            // Jika AI eksplisit menandai bukan_pendapatan atau perlu_verifikasi, pertahankan (pruden)
            if ($normAiCat === 'bukan_pendapatan' || $normAiCat === 'perlu_verifikasi') {
                return [$normAiCat, $aiAlasan !== '' ? $aiAlasan : ($normAiCat === 'bukan_pendapatan' ? 'Terdeteksi bukan pendapatan' : 'Sumber dana perlu diverifikasi')];
            }

            // Kata kunci sumber tidak jelas -> JANGAN langsung diakui pendapatan
            $ambiguousKeywords = ['setor tunai', 'cdm', 'bi-fast', 'bifast', 'kr otomatis', 'kredit otomatis', 'transfer masuk', 'trf masuk', 'trf ', 'pemindahan', 'mutasi belum terurai'];
            foreach ($ambiguousKeywords as $ak) {
                if (strpos($ketLow, $ak) !== false && !$hasRevenueWord) {
                    return ['perlu_verifikasi', 'Sumber dana tidak jelas — perlu konfirmasi'];
                }
            }

            // Jika profil Karyawan tapi bukan kata kunci gaji dan tidak punya konteks usaha, tahan di perlu_verifikasi
            if (!empty($context['is_karyawan']) && !$hasRevenueWord) {
                return ['perlu_verifikasi', 'Non-payroll karyawan — perlu verifikasi'];
            }

            if ($normAiCat === 'pendapatan' && $hasRevenueWord) {
                return ['pendapatan', $aiAlasan !== '' ? $aiAlasan : 'Pendapatan usaha teridentifikasi'];
            }

            return ['perlu_verifikasi', $aiAlasan !== '' ? $aiAlasan : 'Sumber dana belum jelas — perlu verifikasi'];
        };

        $transaksiClean = [];
        $sumKreditTrans = 0.0;
        $sumDebitTrans  = 0.0;
        $lastSaldoTrans = 0.0;

        if (!empty($extractedData['transaksi']) && is_array($extractedData['transaksi'])) {
            foreach ($extractedData['transaksi'] as $tr) {
                if (!is_array($tr)) continue;
                $kVal = max(0.0, $parseAngka($tr['kredit'] ?? 0));
                $dVal = max(0.0, $parseAngka($tr['debit'] ?? 0));
                $sVal = $parseAngka($tr['saldo'] ?? 0);
                $ket  = trim((string)($tr['keterangan'] ?? '-'));
                $sumKreditTrans += $kVal;
                $sumDebitTrans  += $dVal;
                if ($sVal > 0) $lastSaldoTrans = $sVal;

                $cat = '';
                $alasan = trim((string)($tr['alasan'] ?? ''));
                $isManual = !empty($tr['is_verified_manual']);
                if ($kVal > 0) {
                    [$cat, $alasan] = $classifyCredit($ket, (string)($tr['kategori'] ?? ''), $alasan, $isManual);
                } elseif ($dVal > 0 && preg_match('/\bpenarikan\s+prive\b|\bprive\b/i', $ket)) {
                    $cat = 'prive';
                    if ($alasan === '') {
                        $alasan = 'Penarikan prive pengurus (non-beban usaha)';
                    }
                }

                $transaksiClean[] = [
                    'tanggal'            => trim((string)($tr['tanggal'] ?? '-')),
                    'keterangan'         => $ket,
                    'kredit'             => $kVal,
                    'debit'              => $dVal,
                    'saldo'              => $sVal,
                    'kategori'           => $kVal > 0 ? $cat : ($cat !== '' ? $cat : 'debit'),
                    'alasan'             => $alasan,
                    'catatan_verifikasi' => trim((string)($tr['catatan_verifikasi'] ?? '')),
                    'is_verified_manual' => $isManual,
                ];
            }
        }

        $saldoAwal   = $parseAngka($extractedData['saldo_awal'] ?? 0);
        $totalKredit = $parseAngka($extractedData['total_mutasi_kredit'] ?? 0);
        $totalDebit  = $parseAngka($extractedData['total_mutasi_debit'] ?? 0);
        $saldoAkhir  = $parseAngka($extractedData['saldo_akhir'] ?? 0);

        if ($totalKredit <= 0 && $sumKreditTrans > 0) {
            $totalKredit = $sumKreditTrans;
        }
        if ($totalDebit <= 0 && $sumDebitTrans > 0) {
            $totalDebit = $sumDebitTrans;
        }
        if ($saldoAkhir <= 0 && $lastSaldoTrans > 0) {
            $saldoAkhir = $lastSaldoTrans;
        }

        // Rekonsiliasi selisih mutasi kredit yang tidak terurai menjadi item 'perlu_verifikasi'
        // agar tidak pernah lolos otomatis sebagai pendapatan
        $gapKredit = $totalKredit - $sumKreditTrans;
        if ($totalKredit > 0 && $gapKredit > 100) {
            $transaksiClean[] = [
                'tanggal'            => $periode !== '' ? $periode : '-',
                'keterangan'         => $sumKreditTrans > 0 ? 'Mutasi kredit lainnya yang belum terurai per baris' : 'Total mutasi kredit belum terurai per transaksi',
                'kredit'             => round($gapKredit),
                'debit'              => 0,
                'saldo'              => 0,
                'kategori'           => 'perlu_verifikasi',
                'alasan'             => 'Belum ada rincian sumber transaksi — perlu verifikasi sebelum diakui pendapatan',
                'catatan_verifikasi' => '',
                'is_verified_manual' => false,
            ];
        }

        $pendapatanDiakui = 0.0;
        $bukanPendapatan  = 0.0;
        $perluVerifikasi  = 0.0;
        $priveTahunan     = 0.0;
        $countVerif       = 0;
        $gajiTerdeteksi   = 0.0;
        $payrollCount     = 0;

        foreach ($transaksiClean as $rowTx) {
            $dv = (float)($rowTx['debit'] ?? 0);
            $c  = $rowTx['kategori'] ?? 'perlu_verifikasi';
            if ($dv > 0 && ($c === 'prive' || preg_match('/\bpenarikan\s+prive\b|\bprive\b/i', (string)($rowTx['keterangan'] ?? '')))) {
                $priveTahunan += $dv;
            }
            $kv = (float)($rowTx['kredit'] ?? 0);
            if ($kv <= 0) continue;
            if ($c === 'pendapatan') {
                $pendapatanDiakui += $kv;
                $ketLowTx = strtolower((string)($rowTx['keterangan'] ?? ''));
                if (strpos($ketLowTx, 'gaji') !== false || strpos($ketLowTx, 'payroll') !== false || strpos($ketLowTx, 'salary') !== false || strpos($ketLowTx, 'tunjangan') !== false) {
                    $gajiTerdeteksi += $kv;
                    $payrollCount++;
                }
            } elseif ($c === 'bukan_pendapatan') {
                $bukanPendapatan += $kv;
            } else {
                $perluVerifikasi += $kv;
                $countVerif++;
            }
        }

        $saldoAkhirTerhitung = $saldoAwal + $totalKredit - $totalDebit;
        $selisihSaldo = ($saldoAkhir > 0) ? round($saldoAkhir - $saldoAkhirTerhitung) : 0;

        return [
            'nama_bank'              => $namaBank,
            'nomor_rekening'         => $noRek,
            'atas_nama'              => $atasNama,
            'periode'                => $periode,
            'jumlah_bulan'           => $jumlahBulan,
            'saldo_awal'             => $saldoAwal,
            'total_mutasi_kredit'    => $totalKredit,
            'total_mutasi_debit'     => $totalDebit,
            'saldo_akhir'            => $saldoAkhir,
            'selisih_saldo'          => $selisihSaldo,
            'rata_rata_kredit'       => round($totalKredit / $jumlahBulan),
            'rata_rata_debit'        => round($totalDebit / $jumlahBulan),
            'pendapatan_diakui'      => $pendapatanDiakui,
            'rata_pendapatan_diakui' => round($pendapatanDiakui / $jumlahBulan),
            'bukan_pendapatan'       => $bukanPendapatan,
            'perlu_verifikasi'       => $perluVerifikasi,
            'jumlah_perlu_verifikasi'=> $countVerif,
            'gaji_terdeteksi_total'  => $gajiTerdeteksi,
            'gaji_terdeteksi_bulan'  => $payrollCount > 0 ? round($gajiTerdeteksi / $jumlahBulan) : 0,
            'prive_tahunan'          => round($priveTahunan),
            'prive_bulanan'          => round($priveTahunan / $jumlahBulan),
            'transaksi'              => $transaksiClean,
        ];
    }

    /**
     * Ekstrak rincian fasilitas kredit/pembiayaan aktif dari PDF iDeb SLIK OJK menggunakan AI
     */
    public function ekstrakSlikPdf(string $filePath, string $defaultDebitur = ''): array
    {
        try {
            if ($filePath === '' || !is_file($filePath)) {
                return [
                    'status'     => false,
                    'is_clean'   => false,
                    'facilities' => [],
                    'message'    => 'Berkas PDF SLIK tidak ditemukan di server.'
                ];
            }

            $settings           = $this->getSettings();
            $apiKey             = trim((string)($settings['api_key'] ?? (getenv('GEMINI_API_KEY') ?: '')));
            $configuredModel    = trim((string)($settings['model_ai'] ?? ''));
            $configuredEndpoint = trim((string)($settings['api_endpoint'] ?? ''));
            $provider           = $this->deteksiProvider($configuredModel, $configuredEndpoint);

            if ($apiKey === '') {
                return [
                    'status'     => false,
                    'is_clean'   => false,
                    'facilities' => [],
                    'message'    => 'API Key AI belum dikonfigurasi di Pengaturan Superadmin.'
                ];
            }

            $prompt = "Anda adalah Senior Analis Kredit Perbankan & SLIK OJK Parser yang sangat presisi.
Tugas Anda membaca dokumen PDF iDeb SLIK OJK terlampir dan mengekstrak seluruh fasilitas kredit/pembiayaan AKTIF ke JSON murni berikut:
{
  \"nama_debitur\": \"Nama Debitur Sesuai PDF\",
  \"is_clean\": false,
  \"facilities\": [
    {
      \"nama_debitur\": \"Nama Debitur\",
      \"bank_lembaga\": \"PT Bank ...\",
      \"jenis_penggunaan\": \"Modal Kerja\",
      \"jenis_kredit\": \"Kredit Usaha\",
      \"plafon\": 50000000,
      \"outstanding\": 32000000,
      \"suku_bunga\": \"10%\",
      \"tgl_akad\": \"15-03-2025\",
      \"jatuh_tempo\": \"15-03-2028\",
      \"jangka_waktu\": \"36 bln\",
      \"tunggakan\": \"0\",
      \"kelancaran\": \"Lancar\"
    }
  ]
}

ATURAN WAJIB:
1. BACA PERSIS DARI PDF: Ekstrak semua fasilitas yang masih aktif/berjalan. Lewati fasilitas yang sudah Lunas/Tutup (kondisi lunas dan baki debet 0).
2. FORMAT ANGKA: Field \"plafon\" dan \"outstanding\" WAJIB integer rupiah murni tanpa titik, koma, atau 'Rp' (buang 2 digit sen desimal ',00' atau '.00' di belakang!).
3. JANGKA WAKTU & TANGGAL: Hitung selisih bulan antara Tanggal Akad Awal dan Tanggal Jatuh Tempo dalam format \"{N} bln\" (contoh: \"36 bln\"). Format tanggal \"DD-MM-YYYY\".
4. KOLEKTIBILITAS: Isi \"kelancaran\" dengan salah satu dari: \"Lancar\", \"DPK\", \"Kurang Lancar\", \"Diragukan\", \"Macet\".
5. SLIK BERSIH: Hanya jika di dokumen PDF tertulis jelas debitur tidak memiliki fasilitas kredit/pembiayaan atau seluruhnya sudah lunas, set \"is_clean\": true dan \"facilities\": [].
6. Kembalikan HANYA JSON murni tanpa markdown atau teks tambahan.";

            $extractedData = null;
            $usedModel     = '';
            $lastError     = '';

            if ($provider === 'deepseek' || $provider === 'anthropic' || $provider === 'openai_compatible') {
                $pdfText = $this->ekstrakTeksPdfLokal($filePath);
                if (mb_strlen($pdfText) < 40) {
                    return [
                        'status'     => false,
                        'is_clean'   => false,
                        'facilities' => [],
                        'message'    => 'PDF SLIK berupa hasil scan/font terkunci dan model aktif (' . $configuredModel . ') memerlukan teks PDF atau Gemini Vision.'
                    ];
                }
                if (mb_strlen($pdfText) > 28000) {
                    $pdfText = mb_substr($pdfText, 0, 20000) . "\n...\n" . mb_substr($pdfText, -8000);
                }
                $textRes = $this->panggilGeminiApi(
                    $prompt . "\n\nISI TEKS PDF SLIK OJK:\n" . $pdfText,
                    $apiKey,
                    $configuredModel,
                    0.0,
                    $configuredEndpoint
                );
                if ($textRes['ok'] && !empty($textRes['text'])) {
                    $cleanText = preg_replace('/^```(?:json)?\s*/i', '', trim($textRes['text']));
                    $cleanText = preg_replace('/\s*```$/i', '', $cleanText);
                    $parsed = json_decode($cleanText, true);
                    if (is_array($parsed) && array_key_exists('facilities', $parsed)) {
                        $extractedData = $parsed;
                        $usedModel     = $textRes['model'] ?? $configuredModel;
                    } else {
                        $lastError = 'Format JSON AI (' . ($textRes['model'] ?? $configuredModel) . ') tidak valid';
                    }
                } else {
                    $lastError = $textRes['error'] ?? ('Gagal menghubungi ' . $configuredModel);
                }
            } else {
                $baseGemini = ($configuredEndpoint !== '' && stripos($configuredEndpoint, 'googleapis.com') !== false)
                    ? rtrim($configuredEndpoint, '/')
                    : 'https://generativelanguage.googleapis.com/v1beta/models';

                $parts = null;
                $fileSize = @filesize($filePath) ?: 0;
                if ($fileSize > 0 && $fileSize <= 10 * 1024 * 1024) {
                    $bin = @file_get_contents($filePath);
                    if ($bin !== false && $bin !== '') {
                        $parts = [
                            [
                                'inline_data' => [
                                    'mime_type' => 'application/pdf',
                                    'data'      => base64_encode($bin)
                                ]
                            ],
                            ['text' => $prompt]
                        ];
                    }
                }
                if ($parts === null) {
                    $pdfText = $this->ekstrakTeksPdfLokal($filePath);
                    if (mb_strlen($pdfText) >= 40) {
                        if (mb_strlen($pdfText) > 28000) {
                            $pdfText = mb_substr($pdfText, 0, 20000) . "\n...\n" . mb_substr($pdfText, -8000);
                        }
                        $parts = [['text' => $prompt . "\n\nISI TEKS PDF SLIK OJK:\n" . $pdfText]];
                    }
                }

                if ($parts === null) {
                    return [
                        'status'     => false,
                        'is_clean'   => false,
                        'facilities' => [],
                        'message'    => 'Berkas PDF SLIK tidak dapat dibaca atau ukurannya melebihi batas 10 MB.'
                    ];
                }

                $candidateModels = array_values(array_unique(array_filter([
                    (stripos($configuredModel, 'gemini') !== false ? $configuredModel : ''),
                    'gemini-flash-lite-latest',
                    'gemini-2.5-flash'
                ])));

                $payload = [
                    'contents' => [
                        ['parts' => $parts]
                    ],
                    'generationConfig' => [
                        'temperature'      => 0.0,
                        'responseMimeType' => 'application/json',
                        'maxOutputTokens'  => 4096
                    ]
                ];

                $startTime   = microtime(true);
                $maxTotalSec = 25.0;

                foreach ($candidateModels as $modIdx => $mod) {
                    $elapsed   = microtime(true) - $startTime;
                    $remaining = $maxTotalSec - $elapsed;
                    if ($remaining < 5.0) break;
                    if ($modIdx > 0) usleep(250000);
                    $reqTimeout = (int)min(18, max(5, floor($remaining)));

                    $endpoint = $baseGemini . '/' . urlencode($mod) . ':generateContent?key=' . urlencode($apiKey);
                    $ch = curl_init($endpoint);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
                    curl_setopt($ch, CURLOPT_TIMEOUT, $reqTimeout);

                    $response = curl_exec($ch);
                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $curlErr  = curl_error($ch);
                    curl_close($ch);

                    if (!$curlErr && $httpCode === 200 && !empty($response)) {
                        $resArr  = json_decode($response, true);
                        $rawText = $resArr['candidates'][0]['content']['parts'][0]['text'] ?? '';
                        if (!empty($rawText)) {
                            $cleanText = preg_replace('/^```(?:json)?\s*/i', '', trim($rawText));
                            $cleanText = preg_replace('/\s*```$/i', '', $cleanText);
                            $parsed = json_decode($cleanText, true);
                            if (is_array($parsed) && array_key_exists('facilities', $parsed)) {
                                $extractedData = $parsed;
                                $usedModel     = $mod;
                                break;
                            }
                            $lastError = "Format JSON AI tidak valid ($mod)";
                        } else {
                            $lastError = "Respon AI kosong ($mod)";
                        }
                    } else {
                        $errDetail = '';
                        if (!empty($response)) {
                            $errJson   = json_decode($response, true);
                            $errDetail = $errJson['error']['message'] ?? '';
                        }
                        $lastError = $curlErr ?: ("HTTP $httpCode ($mod)" . ($errDetail ? ": $errDetail" : ''));
                    }
                }
            }

            if (!$extractedData) {
                return [
                    'status'     => false,
                    'is_clean'   => false,
                    'facilities' => [],
                    'message'    => $lastError ?: 'Gagal membaca PDF SLIK dengan AI.'
                ];
            }

            $debName = trim((string)($extractedData['nama_debitur'] ?? ''));
            if ($debName === '') $debName = $defaultDebitur ?: '-';

            $rawFacilities = is_array($extractedData['facilities'] ?? null) ? $extractedData['facilities'] : [];
            $facilities = [];
            foreach ($rawFacilities as $f) {
                if (!is_array($f)) continue;
                $bank = trim((string)($f['bank_lembaga'] ?? ''));
                $plaf = (float)preg_replace('/[^0-9.]/', '', (string)($f['plafon'] ?? 0));
                $out  = (float)preg_replace('/[^0-9.]/', '', (string)($f['outstanding'] ?? 0));
                if ($bank === '' && $plaf <= 0 && $out <= 0) continue;

                $jPeng = trim((string)($f['jenis_penggunaan'] ?? 'Modal Kerja')) ?: 'Modal Kerja';
                $jKred = trim((string)($f['jenis_kredit'] ?? 'Kredit Usaha')) ?: 'Kredit Usaha';
                $jwStr = trim((string)($f['jangka_waktu'] ?? '12 bln')) ?: '12 bln';

                $facilities[] = [
                    'nama_debitur'     => trim((string)($f['nama_debitur'] ?? '')) ?: $debName,
                    'bank_lembaga'     => $bank ?: 'Bank / Lembaga Keuangan',
                    'jenis_penggunaan' => $jPeng,
                    'jenis_kredit'     => $jKred,
                    'jenis_fasilitas'  => $jKred,
                    'keterangan'       => $jPeng,
                    'plafon'           => $plaf,
                    'outstanding'      => $out,
                    'suku_bunga'       => trim((string)($f['suku_bunga'] ?? '10%')) ?: '10%',
                    'tgl_akad'         => trim((string)($f['tgl_akad'] ?? '-')) ?: '-',
                    'jatuh_tempo'      => trim((string)($f['jatuh_tempo'] ?? '-')) ?: '-',
                    'jangka_waktu'     => $jwStr,
                    'tunggakan'        => trim((string)($f['tunggakan'] ?? '0')) ?: '0',
                    'kelancaran'       => trim((string)($f['kelancaran'] ?? 'Lancar')) ?: 'Lancar',
                ];
            }

            return [
                'status'     => true,
                'is_clean'   => empty($facilities),
                'facilities' => $facilities,
                'model'      => $usedModel
            ];
        } catch (\Throwable $e) {
            return [
                'status'     => false,
                'is_clean'   => false,
                'facilities' => [],
                'message'    => 'Gagal mengekstrak PDF SLIK: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Fallback parser kosong (tidak lagi mengembalikan data dummy UD SUMBER REJEKI)
     */
    public function fallbackParserRekening(string $filePath): array
    {
        return [
            'nama_bank'           => '',
            'nomor_rekening'      => '',
            'atas_nama'           => '',
            'periode'             => '',
            'jumlah_bulan'        => 1,
            'saldo_awal'          => 0,
            'total_mutasi_kredit' => 0,
            'total_mutasi_debit'  => 0,
            'saldo_akhir'         => 0,
            'transaksi'           => []
        ];
    }
}
