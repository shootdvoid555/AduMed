<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvTemplateController extends Controller
{
    public function students(): StreamedResponse
    {
        return $this->csv('students_template.csv', [
            'student_number', 'first_name', 'last_name', 'middle_initial',
            'suffix', 'birthdate', 'email', 'phone', 'college', 'department', 'program',
        ], [
            '202312345', 'Juan', 'Dela Cruz', 'M', '', '2001-05-14', 'juan.delacruz@adamson.edu.ph',
            '09171234567', 'College of Engineering', 'Computer Engineering', 'BS Computer Engineering',
        ]);
    }

    public function employees(): StreamedResponse
    {
        return $this->csv('employees_template.csv', [
            'employee_number', 'first_name', 'last_name', 'middle_initial',
            'suffix', 'birthdate', 'email', 'phone', 'department',
        ], [
            '2024001234', 'Maria', 'Santos', 'L', '', '1985-11-02', 'maria.santos@adamson.edu.ph',
            '09179876543', 'Registrar\'s Office',
        ]);
    }

    public function inventoryItems(): StreamedResponse
    {
        return $this->csv('inventory_items_template.csv', [
            'item_code', 'category', 'name', 'unit',
            'beginning_balance', 'critical_threshold', 'description',
        ], [
            'MED-0001', 'Medicine', 'Paracetamol 500mg', 'tablet', '200', '50', 'Pain reliever / antipyretic',
        ]);
    }

    /**
     * @param  string[]  $header
     * @param  string[]  $exampleRow
     */
    private function csv(string $filename, array $header, array $exampleRow): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $exampleRow) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $header);
            fputcsv($handle, $exampleRow);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
