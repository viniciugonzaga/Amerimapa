<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Turma. */
class SchoolClass extends Model
{
    public const COLORS = ['blue', 'green', 'orange', 'pink', 'purple', 'teal'];

    protected $fillable = ['name', 'grade', 'color', 'teacher_id', 'join_code'];

    protected static function booted(): void
    {
        static::creating(function (SchoolClass $class) {
            $class->join_code ??= self::newJoinCode();
        });
    }

    /** Código curto e fácil de ditar (sem 0/O, 1/I). */
    public static function newJoinCode(): string
    {
        do {
            $code = collect(range(1, 6))->map(fn () => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)])->implode('');
        } while (self::query()->where('join_code', $code)->exists());

        return $code;
    }

    public static function findByCode(?string $code): ?self
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : self::query()->where('join_code', $code)->first();
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(User::class, 'school_class_id')->where('role', User::STUDENT);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'grade' => $this->grade,
            'color' => $this->color,
            'joinCode' => $this->join_code,
            'teacherId' => $this->teacher_id,
            'studentsCount' => $this->students_count ?? $this->students()->count(),
        ];
    }
}
