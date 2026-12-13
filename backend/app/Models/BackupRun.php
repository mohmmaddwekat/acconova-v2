<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'groups' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function relativePath(): string
    {
        return 'backups/'.$this->organization_id.'/'.$this->file_name;
    }
}
