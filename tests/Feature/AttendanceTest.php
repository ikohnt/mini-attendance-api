<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Shift $shift;

    private WorkSite $site;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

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
            'password' => 'password',
            'role' => 'operator',
        ]);
    }

    public function test_login_returns_token_with_valid_credentials_and_401_with_invalid(): void
    {
        $this->postJson('/api/login', [
            'employee_code' => 'OP001',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonStructure(['token']);

        $this->postJson('/api/login', [
            'employee_code' => 'OP001',
            'password' => 'salah',
        ])->assertUnauthorized();
    }

    public function test_check_in_within_radius_and_on_time_succeeds(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 8, 5, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        // ~22 meter dari titik work site
        $response = $this->postJson('/api/attendance/check-in', [
            'lat' => -6.1755924,
            'lng' => 106.8271528,
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => 'on_time',
            ])
            ->assertJsonStructure(['status', 'distance_m', 'check_in_at']);

        $this->assertLessThanOrEqual(100, $response->json('distance_m'));
        $this->assertStringContainsString('+07:00', $response->json('check_in_at'));

        $this->assertDatabaseHas('attendance', [
            'user_id' => $this->operator->id,
            'shift_id' => $this->shift->id,
            'site_id' => $this->site->id,
            'check_in_date' => '2026-12-28',
            'status' => 'on_time',
            'source' => 'gps',
        ]);
    }

    public function test_check_in_outside_radius_returns_422(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 8, 5, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        // ~1.1 km dari titik work site
        $response = $this->postJson('/api/attendance/check-in', [
            'lat' => -6.1853924,
            'lng' => 106.8271528,
        ]);

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'distance_m', 'radius_m']);

        $this->assertGreaterThan(100, $response->json('distance_m'));
        $this->assertDatabaseCount('attendance', 0);
    }

    public function test_check_in_after_shift_start_plus_tolerance_is_marked_late(): void
    {
        // Shift 08:00 + toleransi 10 menit = batas 08:10:00 -> 08:15:00 harus late
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 8, 15, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        $response = $this->postJson('/api/attendance/check-in', [
            'lat' => -6.1753924,
            'lng' => 106.8271528,
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => 'late',
                'distance_m' => 0,
            ]);

        $this->assertDatabaseHas('attendance', [
            'user_id' => $this->operator->id,
            'status' => 'late',
        ]);
    }

    public function test_attendance_endpoints_without_token_return_401(): void
    {
        $this->postJson('/api/attendance/check-in', [
            'lat' => -6.1753924,
            'lng' => 106.8271528,
        ])->assertUnauthorized();

        $this->getJson('/api/attendance/me')
            ->assertUnauthorized();
    }

    public function test_duplicate_check_in_same_day_returns_409(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 8, 0, 0, 'Asia/Jakarta'));
        Sanctum::actingAs($this->operator);

        $payload = [
            'lat' => -6.1753924,
            'lng' => 106.8271528,
        ];

        $this->postJson('/api/attendance/check-in', $payload)->assertCreated();
        $this->postJson('/api/attendance/check-in', $payload)->assertStatus(409);
    }

    public function test_check_in_rejects_out_of_range_coordinates_with_422(): void
    {
        Sanctum::actingAs($this->operator);

        $this->postJson('/api/attendance/check-in', [
            'lat' => 95,
            'lng' => 200,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat', 'lng']);
    }

    public function test_attendance_me_returns_only_authenticated_user_records_newest_first(): void
    {
        $otherUser = User::factory()->create([
            'employee_code' => 'OP002',
        ]);

        $older = Attendance::create([
            'user_id' => $this->operator->id,
            'shift_id' => $this->shift->id,
            'site_id' => $this->site->id,
            'check_in_at' => Carbon::create(2026, 12, 27, 8, 2, 0, 'Asia/Jakarta'),
            'check_in_date' => '2026-12-27',
            'lat' => -6.1753924,
            'lng' => 106.8271528,
            'distance_m' => 5.0,
            'status' => 'on_time',
        ]);

        $newer = Attendance::create([
            'user_id' => $this->operator->id,
            'shift_id' => $this->shift->id,
            'site_id' => $this->site->id,
            'check_in_at' => Carbon::create(2026, 12, 28, 8, 20, 0, 'Asia/Jakarta'),
            'check_in_date' => '2026-12-28',
            'lat' => -6.1753924,
            'lng' => 106.8271528,
            'distance_m' => 12.5,
            'status' => 'late',
        ]);

        Attendance::create([
            'user_id' => $otherUser->id,
            'shift_id' => $this->shift->id,
            'site_id' => $this->site->id,
            'check_in_at' => Carbon::create(2026, 12, 28, 7, 55, 0, 'Asia/Jakarta'),
            'check_in_date' => '2026-12-28',
            'lat' => -6.1753924,
            'lng' => 106.8271528,
            'distance_m' => 3.0,
            'status' => 'on_time',
        ]);

        Sanctum::actingAs($this->operator);

        $response = $this->getJson('/api/attendance/me')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame($newer->id, $response->json('data.0.id'));
        $this->assertSame($older->id, $response->json('data.1.id'));
    }

    public function test_check_in_page_is_accessible(): void
    {
        $this->get('/check-in')
            ->assertOk()
            ->assertSee('Mini Attendance')
            ->assertSee('Check in');
    }
}
