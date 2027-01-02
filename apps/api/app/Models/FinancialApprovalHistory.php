<?php

namespace App\Models;

class FinancialApprovalHistory extends WorkspaceModel
{
    public $timestamps = false;

    protected $table = 'financial_approval_histories';

    protected $casts = ['created_at' => 'datetime'];
}
