<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $employeeUser;

    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::factory()->create(['role' => 'admin']);
        $this->employeeUser = User::factory()->create(['role' => 'employee']);

        $department = Department::factory()->create();
        $this->employee = Employee::factory()->create(['department_id' => $department->id]);
    }

    public function test_employee_can_check_in(): void
    {
        Sanctum::actingAs($this->employeeUser);

        $response = $this->postJson('/api/attendances/check-in', ['employee_id' => $this->employee->id]);

        $response->assertStatus(201)
            ->assertJsonStructure(['id', 'employee_id', 'check_in', 'check_out']);

        $this->assertDatabaseHas('attendances', [
            'employee_id' => $this->employee->id,
            'check_out' => null,
        ]);
    }

    public function test_employee_can_check_out_successfully(): void
    {
        Sanctum::actingAs($this->employeeUser);

        // Create an open check-in record
        $attendance = Attendance::factory()->create([
            'employee_id' => $this->employee->id,
            'check_in' => now()->subHour(),
            'check_out' => null,
        ]);

        $response = $this->postJson('/api/attendances/check-out', ['employee_id' => $this->employee->id]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'employee_id' => $this->employee->id,
        ]);

        $this->assertNotNull($attendance->fresh()->check_out);
    }

    public function test_check_out_fails_if_no_open_check_in_exists(): void
    {
        Sanctum::actingAs($this->employeeUser);

        // Ensure no open check-ins exist
        Attendance::factory()->create([
            'employee_id' => $this->employee->id,
            'check_in' => now()->subDay(),
            'check_out' => now()->subDay()->addHours(8),
        ]);

        $response = $this->postJson('/api/attendances/check-out', ['employee_id' => $this->employee->id]);

        $response->assertStatus(404)
            ->assertJson(['message' => 'No active check-in found to check out from.']);
    }

    public function test_admin_can_list_attendance_records(): void
    {
        Sanctum::actingAs($this->adminUser);

        Attendance::factory()->count(5)->create(['employee_id' => $this->employee->id]);

        $response = $this->getJson('/api/attendances');

        $response->assertStatus(200)
            ->assertJsonCount(5, 'data')
            ->assertJsonStructure(['data' => [['id', 'employee', 'check_in', 'check_out']], 'meta']);
    }

    public function test_admin_can_filter_attendance_by_date_range(): void
    {
        Sanctum::actingAs($this->adminUser);

        Attendance::factory()->create(['employee_id' => $this->employee->id, 'check_in' => Carbon::yesterday()]);
        Attendance::factory()->create(['employee_id' => $this->employee->id, 'check_in' => Carbon::now()->subWeek()]);
        $todayRecord = Attendance::factory()->create(['employee_id' => $this->employee->id, 'check_in' => Carbon::today()]);

        $response = $this->getJson('/api/attendances?date_from='.Carbon::today()->toDateString().'&date_to='.Carbon::today()->toDateString());

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['id' => $todayRecord->id]);
    }

    public function test_admin_can_create_attendance_record(): void
    {
        Sanctum::actingAs($this->adminUser);

        $data = [
            'employee_id' => $this->employee->id,
            'check_in' => '2024-01-01T09:00:00',
            'check_out' => '2024-01-01T17:00:00',
        ];

        $response = $this->postJson('/api/attendances', $data);

        $response->assertStatus(201);
        $this->assertDatabaseHas('attendances', ['employee_id' => $this->employee->id]);
    }

    public function test_store_attendance_fails_with_invalid_data(): void
    {
        Sanctum::actingAs($this->adminUser);

        $data = [
            'employee_id' => 999, // Non-existent employee
            'check_in' => 'not-a-date',
            'check_out' => '2024-01-01T09:00:00', // Before check-in
        ];

        $response = $this->postJson('/api/attendances', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['employee_id', 'check_in', 'check_out']);
    }

    public function test_admin_can_update_attendance_record(): void
    {
        Sanctum::actingAs($this->adminUser);

        $attendance = Attendance::factory()->create(['employee_id' => $this->employee->id]);
        $newCheckOutTime = Carbon::parse($attendance->check_in)->addHours(8)->toDateTimeString();

        $data = [
            'check_out' => $newCheckOutTime,
        ];

        $response = $this->putJson('/api/attendances/'.$attendance->id, $data);

        $response->assertStatus(200);
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'check_out' => $newCheckOutTime,
        ]);
    }

    public function test_update_attendance_fails_with_invalid_data(): void
    {
        Sanctum::actingAs($this->adminUser);

        $attendance = Attendance::factory()->create(['employee_id' => $this->employee->id]);

        $data = [
            'check_in' => 'not-a-date',
        ];

        $response = $this->putJson('/api/attendances/'.$attendance->id, $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['check_in']);
    }

    public function test_admin_can_delete_attendance_record(): void
    {
        Sanctum::actingAs($this->adminUser);

        $attendance = Attendance::factory()->create();

        $response = $this->deleteJson('/api/attendances/'.$attendance->id);

        $response->assertStatus(204);
        $this->assertDatabaseMissing('attendances', ['id' => $attendance->id]);
    }

    public function test_unauthenticated_user_cannot_access_attendance_endpoints(): void
    {
        $this->getJson('/api/attendances')->assertStatus(401);
        $this->postJson('/api/attendances')->assertStatus(401);
        $this->postJson('/api/attendances/check-in')->assertStatus(401);
    }
}