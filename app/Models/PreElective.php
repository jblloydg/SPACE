<?php

declare(strict_types=1);

namespace App\Models;

final class PreElective extends Model
{
    protected static string $table = 'pre_electives';
    protected static array $columns = ['code', 'name', 'description', 'is_active'];
    protected static array $filters = ['is_active' => 't.is_active'];
    protected static array $searchable = ['t.code', 't.name'];
    protected static string $orderBy = 't.code';
}
