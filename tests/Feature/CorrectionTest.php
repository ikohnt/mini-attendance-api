<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Correction;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    use RefreshDatabase;

    private Shift $shift;

    private WorkSite $site;

    private User $operator;

    private User $monitor;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
            'services.gemini.timeout' => 10,
        ]);

        $this->shift = Shift::create([
            'name' => 'Shift Pagi',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 10,
        ]);

        $this->site = WorkSite::create([
            'name' => 'Kantor Pusat Jakarta',
            'lat' => -6.1753924,
            'lng' => 106.8271528,
            'radius_m' => 100,
        ]);

        $this->operator = User::factory()->create([
            'name' => 'Budi Santoso',
            'employee_code' => 'OP001',
            'role' => 'operator',
        ]);

        $this->monitor = User::factory()->create([
            'name' => 'Rina Monitor',
            'employee_code' => 'MN001',
            'role' => 'monitor',
        ]);
    }

    private function geminiResponseBody(array $payload): array
    {
        return [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => json_encode($payload, JSON_THROW_ON_ERROR)],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function fakeGeminiJson(array $payload): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiResponseBody($payload),
                200
            ),
        ]);
    }

    public function test_operator_can_submit_plain_language_correction_saved_as_pending(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 21, 0, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        $this->fakeGeminiJson([
            'date' => '2026-12-27',
            'time' => '08:00',
            'reason' => 'lupa check in',
        ]);

        $response = $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin jam 8',
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => 'pending',
                'requested_date' => '2026-12-27',
                'requested_time' => '08:00:00',
                'reason' => 'lupa check in',
                'raw_text' => 'lupa check in kemarin jam 8',
            ]);

        $this->assertDatabaseHas('corrections', [
            'user_id' => $this->operator->id,
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text');

            return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
                && data_get($request->data(), 'generationConfig.responseMimeType') === 'application/json'
                && str_contains($prompt, '2026-12-28')
                && str_contains($prompt, 'Asia/Jakarta')
                && str_contains($prompt, 'lupa check in kemarin jam 8');
        });
    }

    public function test_correction_with_missing_date_or_time_is_rejected_with_422(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->geminiResponseBody(['date' => '2026-12-27', 'time' => null, 'reason' => 'lupa check in']), 200)
                ->push($this->geminiResponseBody(['date' => null, 'time' => '08:00', 'reason' => 'lupa check in']), 200),
        ]);

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['time']);

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in jam 8',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);

        $this->assertDatabaseCount('corrections', 0);
    }

    public function test_correction_with_future_date_or_future_time_is_rejected_with_422(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->geminiResponseBody(['date' => '2026-12-29', 'time' => '08:00', 'reason' => 'izin besok']), 200)
                ->push($this->geminiResponseBody(['date' => '2026-12-28', 'time' => '11:00', 'reason' => 'nanti']), 200),
        ]);

        // Future date
        $this->postJson('/api/corrections', [
            'text' => 'besok jam 8',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_time']);

        // Same day, future time (11:00 > 10:00 WIB)
        $this->postJson('/api/corrections', [
            'text' => 'hari ini jam 11',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_time']);

        $this->assertDatabaseCount('corrections', 0);
    }

    public function test_gemini_timeout_returns_504_with_clear_message(): void
    {
        Sanctum::actingAs($this->operator);

        Http::fake(function (): never {
            throw new ConnectionException('Connection timed out');
        });

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin jam 8',
        ])
            ->assertStatus(504)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('corrections', 0);
    }

    public function test_gemini_http_error_returns_502_with_clear_message(): void
    {
        Sanctum::actingAs($this->operator);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Internal error'],
            ], 500),
        ]);

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin jam 8',
        ])
            ->assertStatus(502)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('corrections', 0);
    }

    public function test_gemini_invalid_json_returns_502_with_clear_message(): void
    {
        Sanctum::actingAs($this->operator);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'not valid json {{{'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin jam 8',
        ])
            ->assertStatus(502)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('corrections', 0);
    }

    public function test_missing_gemini_api_key_returns_503_without_making_http_call(): void
    {
        config(['services.gemini.key' => '']);
        Sanctum::actingAs($this->operator);
        Http::fake();

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin jam 8',
        ])
            ->assertStatus(503)
            ->assertJsonStructure(['message']);

        Http::assertNothingSent();
    }

    public function test_correction_endpoints_require_authentication(): void
    {
        $correction = Correction::create([
            'user_id' => $this->operator->id,
            'raw_text' => 'lupa check in kemarin jam 8',
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        $this->postJson('/api/corrections', ['text' => 'lupa check in kemarin jam 8'])->assertUnauthorized();
        $this->postJson("/api/corrections/{$correction->id}/approve")->assertUnauthorized();
        $this->postJson("/api/corrections/{$correction->id}/reject")->assertUnauthorized();
    }

    public function test_operator_cannot_approve_or_reject_correction(): void
    {
        $correction = Correction::create([
            'user_id' => $this->operator->id,
            'raw_text' => 'lupa check in kemarin jam 8',
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->operator);

        $this->postJson("/api/corrections/{$correction->id}/approve")->assertForbidden();
        $this->postJson("/api/corrections/{$correction->id}/reject")->assertForbidden();

        $this->assertDatabaseHas('corrections', [
            'id' => $correction->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_monitor_can_approve_pending_correction_and_create_single_attendance(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 9, 0, 0, 'Asia/Jakarta'));

        $correction = Correction::create([
            'user_id' => $this->operator->id,
            'raw_text' => 'lupa check in kemarin jam 8',
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->monitor);

        $this->postJson("/api/corrections/{$correction->id}/approve")
            ->assertOk()
            ->assertJson([
                'id' => $correction->id,
                'status' => 'approved',
                'reviewed_by' => $this->monitor->id,
                'attendance' => [
                    'status' => 'on_time',
                    'source' => 'correction',
                    'check_in_at' => '2026-12-27T08:00:00+07:00',
                ],
            ]);

        $this->assertDatabaseHas('attendance', [
            'user_id' => $this->operator->id,
            'check_in_date' => '2026-12-27',
            'status' => 'on_time',
            'source' => 'correction',
            'lat' => null,
            'lng' => null,
            'distance_m' => null,
        ]);
        $this->assertDatabaseCount('attendance', 1);

        // Re-approving an already approved correction must return 409 and not create a second attendance
        $this->postJson("/api/corrections/{$correction->id}/approve")->assertStatus(409);
        $this->assertDatabaseCount('attendance', 1);
    }

    public function test_approval_does_not_create_second_attendance_record_for_same_day(): void
    {
        Attendance::create([
            'user_id' => $this->operator->id,
            'shift_id' => $this->shift->id,
            'site_id' => $this->site->id,
            'check_in_at' => Carbon::create(2026, 12, 27, 8, 5, 0, 'Asia/Jakarta'),
            'check_in_date' => '2026-12-27',
            'lat' => -6.1753924,
            'lng' => 106.8271528,
            'distance_m' => 10,
            'status' => 'on_time',
        ]);

        $correction = Correction::create([
            'user_id' => $this->operator->id,
            'raw_text' => 'lupa check in kemarin jam 8',
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->monitor);

        $this->postJson("/api/corrections/{$correction->id}/approve")
            ->assertStatus(409);

        $this->assertDatabaseCount('attendance', 1);
        $this->assertDatabaseHas('corrections', [
            'id' => $correction->id,
            'status' => 'pending',
        ]);
    }

    public function test_monitor_can_reject_pending_correction_without_creating_attendance(): void
    {
        $correction = Correction::create([
            'user_id' => $this->operator->id,
            'raw_text' => 'lupa check in kemarin jam 8',
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->monitor);

        $this->postJson("/api/corrections/{$correction->id}/reject")
            ->assertOk()
            ->assertJson([
                'id' => $correction->id,
                'status' => 'rejected',
                'reviewed_by' => $this->monitor->id,
            ]);

        $this->assertDatabaseHas('corrections', [
            'id' => $correction->id,
            'status' => 'rejected',
            'reviewed_by' => $this->monitor->id,
        ]);
        $this->assertDatabaseCount('attendance', 0);

        // Cannot approve or reject after rejection
        $this->postJson("/api/corrections/{$correction->id}/approve")->assertStatus(409);
        $this->postJson("/api/corrections/{$correction->id}/reject")->assertStatus(409);
    }

    public function test_monitor_cannot_approve_their_own_correction(): void
    {
        $ownCorrection = Correction::create([
            'user_id' => $this->monitor->id,
            'raw_text' => 'lupa check in kemarin jam 8',
            'requested_date' => '2026-12-27',
            'requested_time' => '08:00:00',
            'reason' => 'lupa check in',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->monitor);

        $this->postJson("/api/corrections/{$ownCorrection->id}/approve")
            ->assertForbidden()
            ->assertJson(['message' => 'You cannot approve your own correction.']);

        $this->postJson("/api/corrections/{$ownCorrection->id}/reject")
            ->assertForbidden()
            ->assertJson(['message' => 'You cannot reject your own correction.']);

        $this->assertDatabaseHas('corrections', [
            'id' => $ownCorrection->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_corrections_endpoint_is_rate_limited(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 21, 0, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        $this->fakeGeminiJson([
            'date' => '2026-12-27',
            'time' => '08:00',
            'reason' => 'lupa check in',
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/corrections', [
                'text' => 'lupa check in kemarin jam 8',
            ])->assertCreated();
        }

        $this->postJson('/api/corrections', [
            'text' => 'lupa check in kemarin jam 8',
        ])->assertTooManyRequests();

        Http::assertSentCount(10);
    }
}
