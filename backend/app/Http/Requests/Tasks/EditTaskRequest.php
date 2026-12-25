<?php

namespace App\Http\Requests\Tasks;

class EditTaskRequest extends TaskItemRequest
{
    protected bool $mustBeVisible = false;

    protected bool $mustBeEditable = true;
}
