<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\InstructorRegistration;

class InstructorImportController extends PersonnelImportController
{
    protected const ROLE = 'instructor';
    protected const TITLE = 'Instructors';
    protected const PREFIX = 'instructors';
    protected const REGISTRATION = InstructorRegistration::class;
    protected const UNIT_ID = 'department_id';
    protected const UNIT_CODE = 'department_code';
    protected const UNIT_LABEL = 'department';
    protected const COLUMNS = ['employee_no', 'first_name', 'middle_name', 'last_name', 'email', 'department_code', 'name_prefix', 'professional_credentials'];

    protected function units(): array
    {
        return Department::active()->pluck('id', 'department_code')->all();
    }
}