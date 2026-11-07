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
            'suffix', 'birthdate', 'email', 'college', 'department', 'program',
        ], [
            '202312345', 'Juan', 'Dela Cruz', 'M', '', '2001-05-14', 'juan.delacruz@adamson.edu.ph',
            'College of Engineering', 'Computer Engineering', 'BS Computer Engineering',
        ]);
    }

    public function employees(): StreamedResponse
    {
        return $this->csv('employees_template.csv', [
            'employee_number', 'first_name', 'last_name', 'middle_initial',
            'suffix', 'birthdate', 'email', 'department',
        ], [
            '2024001234', 'Maria', 'Santos', 'L', '', '1985-11-02', 'maria.santos@adamson.edu.ph',
            'Registrar’s Office',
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

    /** Columns match MasterlistImportService (office_name, population, term). */
    public function masterlistOffices(): StreamedResponse
    {
        return $this->csv('masterlist_offices_template.csv', [
            'office_name', 'population', 'term',
        ], [
            'Registrar’s Office', '45', '1st Semester 2026-2027',
        ]);
    }

    /** Columns match MasterlistImportService (college_name, population, term). */
    public function masterlistColleges(): StreamedResponse
    {
        return $this->csv('masterlist_colleges_template.csv', [
            'college_name', 'population', 'term',
        ], [
            'College of Engineering', '1200', '1st Semester 2026-2027',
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
