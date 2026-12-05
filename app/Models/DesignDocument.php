<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DesignDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PDF проекта целиком: из любой его страницы можно сделать этаж.
 *
 * @property int $id
 * @property int $design_project_id
 * @property string $name исходное имя файла
 * @property string $path PDF на диске local; миниатюры — в папке рядом (path без «.pdf»)
 * @property int $pages
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DesignProject $project
 */
#[Fillable(['design_project_id', 'name', 'path', 'pages'])]
class DesignDocument extends Model
{
    /** @use HasFactory<DesignDocumentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pages' => 'integer'];
    }

    /**
     * @return BelongsTo<DesignProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    /** Папка миниатюр страниц. */
    public function thumbnailsFolder(): string
    {
        return preg_replace('/\.pdf$/i', '', $this->path) ?? $this->path;
    }

    public function thumbnailPath(int $page): string
    {
        return $this->thumbnailsFolder().'/p-'.$page.'.png';
    }
}
