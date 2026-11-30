<?php

namespace App\Http\Controllers;

use App\Models\OfficeUnit;
use App\Services\StaffRegistration;

class StaffImportController extends PersonnelImportController
{
    protected const ROLE = 'staff';
    protected const TITLE = 'Staff';
    protected const PREFIX = 'non-teaching-staff';
    protected const REGISTRATION = StaffRegistration::class;
    protected const UNIT_ID = 'office_unit_id';
    protected const UNIT_CODE = 'office_code';
    protected const UNIT_LABEL = 'office';
    protected const COLUMNS = ['employee_no', 'first_name', 'middle_name', 'last_name', 'email', 'office_code', 'name_prefix', 'name_suffix'];

    protected function units(): array
    {
        return OfficeUnit::where('is_active', true)->pluck('id', 'code')->all();
    }
}