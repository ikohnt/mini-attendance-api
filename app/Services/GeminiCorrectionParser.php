<?php

namespace App\Services;

use App\Exceptions\GeminiCorrectionException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class GeminiCorrectionParser
{
    private const ENDPOINT_TEMPLATE = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /**
     * Parse plain-language Indonesian attendance correction text into structured fields.
     *
     * @return array{date: ?string, time: ?string, reason: ?string}
     *
     * @throws GeminiCorrectionException
     */
    public function parse(string $text, ?Carbon $today = null): array
    {
        $apiKey = (string) config('services.gemini.key', '');
        if ($apiKey === '') {
            throw GeminiCorrectionException::notConfigured();
        }

        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $timeout = max(1, (int) config('services.gemini.timeout', 15));
        $referenceDate = ($today ?? now('Asia/Jakarta'))->copy()->timezone('Asia/Jakarta');

        $url = sprintf(self::ENDPOINT_TEMPLATE, rawurlencode($model));

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->acceptJson()
                ->post($url, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                [
                                    'text' => $this->buildPrompt($text, $referenceDate),
                                ],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'date' => [
                                    'type' => 'STRING',
                                    'nullable' => true,
                                    'description' => 'Date in YYYY-MM-DD format, or null if not stated.',
                                ],
                                'time' => [
                                    'type' => 'STRING',
                                    'nullable' => true,
                                    'description' => '24-hour time in HH:MM format, or null if not stated.',
                                ],
                                'reason' => [
                                    'type' => 'STRING',
                                    'nullable' => true,
                                    'description' => 'Short reason extracted from the text, or null if not stated.',
                                ],
                            ],
                            'required' => ['date', 'time', 'reason'],
                        ],
                    ],
                ]);
        } catch (ConnectionException $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'timed out') || str_contains($msg, 'curl error 28')) {
                throw GeminiCorrectionException::timeout();
            }

            throw GeminiCorrectionException::connectionFailed();
        }

        if ($response->failed()) {
            throw GeminiCorrectionException::requestFailed($response->status());
        }

        $rawJson = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($rawJson) || trim($rawJson) === '') {
            throw GeminiCorrectionException::invalidResponse();
        }

        $decoded = json_decode($rawJson, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw GeminiCorrectionException::invalidResponse();
        }

        if (! array_key_exists('date', $decoded) || ! array_key_exists('time', $decoded) || ! array_key_exists('reason', $decoded)) {
            throw GeminiCorrectionException::invalidResponse();
        }

        return [
            'date' => $this->normalizeNullableString($decoded['date']),
            'time' => $this->normalizeNullableString($decoded['time']),
            'reason' => $this->normalizeNullableString($decoded['reason']),
        ];
    }

    private function buildPrompt(string $text, Carbon $referenceDate): string
    {
        $todayIso = $referenceDate->toDateString();
        $dayName = $referenceDate->locale('id')->isoFormat('dddd');

        return implode("\n", [
            'Extract attendance correction fields from the Indonesian employee message below.',
            "Today's date (Asia/Jakarta): {$todayIso} ({$dayName}).",
            'Return ONLY valid JSON with keys: "date", "time", "reason".',
            'Rules:',
            '- "date": resolve relative Indonesian dates (e.g. "hari ini", "kemarin") using today\'s date and format as YYYY-MM-DD. If no date is stated, use null.',
            '- "time": format as 24-hour HH:MM (e.g. "jam 8" -> "08:00", "jam 8 lewat 15" -> "08:15"). If no time is stated, use null.',
            '- "reason": concise reason mentioned in the message (e.g. "lupa check in"). If not stated, use null.',
            '- Never guess or invent values that are not explicitly stated in the message. Use null instead.',
            '',
            "Employee message: {$text}",
        ]);
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw GeminiCorrectionException::invalidResponse();
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
