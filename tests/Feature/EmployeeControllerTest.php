<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmployeeControllerTest extends TestCase
{
    use RefreshDatabase, WithFaker;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    /** @test */
    public function it_can_create_an_employee(): void
    {
        $department = Department::factory()->create();
        $employeeData = [
            'first_name' => $this->faker->firstName,
            'last_name' => $this->faker->lastName,
            'email' => $this->faker->unique()->safeEmail,
            'department_id' => $department->id,
            'position' => 'Software Engineer',
            'status' => 'active',
            'joining_date' => now()->subYear()->format('Y-m-d'),
        ];

        $response = $this->postJson('/api/employees', $employeeData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'first_name',
                    'last_name',
                    'email',
                    'department_id',
                ]
            ])
            ->assertJsonFragment(['email' => $employeeData['email']]);

        $this->assertDatabaseHas('employees', [
            'email' => $employeeData['email'],
            'department_id' => $department->id,
        ]);
    }

    /** @test */
    public function it_returns_validation_errors_on_create(): void
    {
        $employeeData = [
            'first_name' => '', // Invalid
            'email' => 'not-an-email', // Invalid
            'department_id' => 999, // Non-existent
        ];

        $response = $this->postJson('/api/employees', $employeeData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'department_id']);
    }

    /** @test */
    public function it_can_list_and_paginate_employees(): void
    {
        Department::factory()->create();
        Employee::factory()->count(25)->create();

        $response = $this->getJson('/api/employees?per_page=10');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 3);
    }

    /** @test */
    public function it_can_filter_employees_by_department(): void
    {
        $departmentA = Department::factory()->create();
        $departmentB = Department::factory()->create();

        Employee::factory()->count(5)->create(['department_id' => $departmentA->id]);
        Employee::factory()->count(3)->create(['department_id' => $departmentB->id]);

        $response = $this->getJson('/api/employees?department_id=' . $departmentA->id);

        $response->assertStatus(200)
            ->assertJsonCount(5, 'data');

        foreach ($response->json('data') as $employee) {
            $this->assertEquals($departmentA->id, $employee['department_id']);
        }
    }

    /** @test */
    public function it_can_search_employees_by_name_and_email(): void
    {
        $department = Department::factory()->create();
        $specificEmployee = Employee::factory()->create([
            'first_name' => 'Johnathan',
            'last_name' => 'Doe',
            'email' => 'john.doe.specific@example.com',
            'department_id' => $department->id,
        ]);
        Employee::factory()->count(10)->create();

        // Search by first name
        $this->getJson('/api/employees?search=Johnathan')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $specificEmployee->id);

        // Search by last name
        $this->getJson('/api/employees?search=Doe')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $specificEmployee->id);

        // Search by email
        $this->getJson('/api/employees?search=john.doe.specific@example.com')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $specificEmployee->id);
    }

    /** @test */
    public function it_can_delete_an_employee(): void
    {
        $employee = Employee::factory()->create();

        $response = $this->deleteJson('/api/employees/' . $employee->id);

        $response->assertStatus(204);

        $this->assertDatabaseMissing('employees', ['id' => $employee->id]);
    }

    /** @test */
    public function it_returns_not_found_on_delete_for_invalid_id(): void
    {
        $response = $this->deleteJson('/api/employees/9999');

        $response->assertStatus(404);
    }
}