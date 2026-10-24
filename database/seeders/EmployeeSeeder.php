<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class EmployeeSeeder extends Seeder
{
    // Employee numbers are YYYY + 6 digits (10 total). The 9999xx tail sits above the real 2026 roster.
    public const DUMMY_RANGE_START = 2026999901;

    public const DUMMY_RANGE_END = 2026999950;

    private const DEPARTMENTS = [
        'Cultural Affairs Office (CAO)',
        'Communications Department',
        'Chemistry Department',
        'Adamson Center for Executive Studies (ACES)',
        'Budget Office',
    ];

    private const FIRST_NAMES = [
        'Rodrigo', 'Elena', 'Fernando', 'Gloria', 'Hector', 'Imelda', 'Julio', 'Karen', 'Leonardo', 'Marilou',
        'Nestor', 'Ofelia', 'Pedro', 'Quennie', 'Roberto', 'Sylvia', 'Tomas', 'Ursula', 'Victor', 'Wendy',
        'Alfredo', 'Belinda', 'Cesar', 'Dolores', 'Ernesto', 'Fely', 'Gerardo', 'Herminia', 'Ivan', 'Julieta',
        'Kevin', 'Leticia', 'Mario', 'Nenita', 'Oscar', 'Perla', 'Quirino', 'Rowena', 'Samuel', 'Trinidad',
        'Ulysses', 'Vilma', 'Wilson', 'Ximena', 'Yolando', 'Zenaida', 'Alberto', 'Bernadette', 'Crisostomo', 'Delia',
    ];

    private const LAST_NAMES = [
        'Del Rosario', 'Aquino', 'Bautista', 'Castillo', 'Dizon', 'Enriquez', 'Fabian', 'Gatdula', 'Herrera', 'Ilagan',
        'Jimenez', 'Katigbak', 'Lazaro', 'Macaraeg', 'Nepomuceno', 'Olivar', 'Pineda', 'Quiambao', 'Robles', 'Serrano',
        'Tolentino', 'Umali', 'Vergara', 'Wong', 'Xavier', 'Yatco', 'Zuniga', 'Alvarado', 'Buenaventura', 'Camacho',
        'Duque', 'Esguerra', 'Franco', 'Gomez', 'Hidalgo', 'Inocencio', 'Javier', 'Kho', 'Leyva', 'Montano',
        'Nazario', 'Ortega', 'Pineda', 'Quimpo', 'Rosales', 'Suarez', 'Tiongson', 'Uy', 'Villamor', 'Wagas',
    ];

    public function run(): void
    {
        // Test data with a shared, known password and must_change_password
        // off — never in production. Mirrors AnalyticsSeedTestDataCommand's
        // refusal, but with no override: a seeder takes no options. Throwing
        // (rather than returning) makes `db:seed` exit non-zero and stops any
        // seeder that calls this one.
        if (app()->environment('production')) {
            throw new \RuntimeException(static::class.' refuses to run in production.');
        }

        Employee::query()
            ->whereBetween('employee_number', [self::DUMMY_RANGE_START, self::DUMMY_RANGE_END])
            ->delete();

        $departmentIds = Department::pluck('id', 'name');

        for ($i = 0; $i < 50; $i++) {
            $employeeNumber = self::DUMMY_RANGE_START + $i;
            $department = self::DEPARTMENTS[$i % count(self::DEPARTMENTS)];

            Employee::query()->updateOrCreate(
                ['employee_number' => $employeeNumber],
                [
                    'last_name' => self::LAST_NAMES[$i],
                    'first_name' => self::FIRST_NAMES[$i],
                    'middle_initial' => chr(random_int(65, 90)),
                    'suffix' => null,
                    'email' => "dummy_{$employeeNumber}@adamson.edu.ph",
                    'phone' => '09' . str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
                    'password' => Hash::make('employee-password'),
                    'department_id' => $departmentIds[$department],
                    'birthdate' => now()->subYears(random_int(25, 55))->subDays(random_int(0, 365))->toDateString(),
                    'sms_opt_out' => false,
                    'email_opt_out' => false,
                    'is_active' => true,
                    'must_change_password' => false,
                ]
            );
        }
    }
}
