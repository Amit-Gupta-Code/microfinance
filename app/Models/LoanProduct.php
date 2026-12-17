<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanProduct extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'hi' && $this->name_hi ? $this->name_hi : $this->name;
    }
}
