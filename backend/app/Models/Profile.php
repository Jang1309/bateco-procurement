<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    protected $table = 'profiles';

    protected $fillable = [
        'user_id',
        'email',
        'name',
        'name2',
        'row_id_job_position',
        'dept_id',
        'address',
        'domicile',
        'customer_id',
        'tel',
        'is_active',
        'birth_date',
        'first_working_date',
        'official_date',
        'resigned_date',
        'row_id_nationality',
        'ethnicity_row_id',
        'religion',
        'marriage_status',
        'row_id_cultural_level',
        'id_card_no',
        'id_card_date',
        'id_card_issue_place',
        'employee_hc',
        'date_hc',
        'address_hc',
        'ex_date_hc',
        'personal_tax_code',
        'employee_bhxh',
        'date_bhxh',
        'employee_bhyt',
        'bank_account',
        'bank_name',
        'major',
        'school',
        'gender',
        'image',
        'employee_id_qltt',
        'employee_id_qlgt',
    ];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'is_active' => 'boolean',
            'birth_date' => 'date',
            'first_working_date' => 'date',
            'official_date' => 'date',
            'resigned_date' => 'date',
            'id_card_date' => 'date',
            'date_hc' => 'date',
            'ex_date_hc' => 'date',
            'date_bhxh' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
