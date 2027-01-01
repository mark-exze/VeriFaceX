<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\Students\StudentDataSanitizer;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $primaryKey = 'user_id';

    public function isAdministrator(): bool
    {
        return $this->role === 'Administrator';
    }

    public function teachingRoutePrefix(): string
    {
        return $this->isAdministrator() ? 'admin.teaching.' : 'instructor.';
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id', 'role_id');
    }

    /**
     * The role name, as a string.
     *
     * This accessor shadows the `role` relation, which means `with('role')` and
     * `with('session.opener.role')` populate the relation but this method used
     * to ignore them and run a fresh query on every read. On a page that
     * resolves an actor for each of several thousand events that turned into
     * tens of thousands of identical single-row selects. Prefer the already
     * loaded relation, then the key we are joining on, and only fall back to
     * the database for a model that arrived without either.
     */
    public function getRoleAttribute(): ?string
    {
        if ($this->relationLoaded('role')) {
            $role = $this->getRelation('role');

            return $role instanceof Role ? $role->role_name : $role;
        }

        if ($this->relationLoaded('roles')) {
            $role = $this->getRelation('roles');
            if ($role instanceof Role) {
                return $role->role_name;
            }
        }

        if (array_key_exists('role_name', $this->attributes)) {
            return $this->attributes['role_name'];
        }

        if ($this->role_id === null) {
            return null;
        }

        return $this->role()->value('role_name');
    }

    public function academicSection()
    {
        return $this->belongsTo(AcademicSection::class, 'academic_section_id', 'section_id');
    }

    public function embeddings()
    {
        return $this->hasMany(FaceEmbedding::class, 'user_id', 'user_id');
    }

    public function faceImages()
    {
        return $this->hasMany(FaceImage::class, 'user_id', 'user_id');
    }

    public function faceReenrollmentRequest()
    {
        return $this->hasOne(FaceReenrollmentRequest::class, 'student_id', 'user_id');
    }

    public function passwordChangeRequests()
    {
        return $this->hasMany(PasswordChangeRequest::class, 'student_id', 'user_id');
    }

    public function canChangePasswordWithoutApproval(): bool
    {
        return $this->must_change_password || $this->password_changed_at === null;
    }

    public function verificationLogs()
    {
        return $this->hasMany(VerificationLog::class, 'user_id', 'user_id');
    }

    public function sessions()
    {
        return $this->hasMany(AttendanceSession::class, 'opened_by', 'user_id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'student_id', 'user_id');
    }

    public function courseOfferings()
    {
        return $this->hasMany(CourseOffering::class, 'instructor_id', 'user_id');
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class, 'user_id', 'user_id');
    }

    public function barcodeCredentials()
    {
        return $this->hasMany(BarcodeCredential::class, 'user_id', 'user_id');
    }

    public function getFullNameAttribute(): string
    {
        return $this->name_with_middle_initial;
    }

    public function getRosterNameAttribute(): string
    {
        return $this->name_with_middle_initial;
    }

    public function getNameWithMiddleInitialAttribute(): string
    {
        return self::formatName($this->last_name, $this->first_name, $this->middle_name);
    }

    public static function formatName(?string $last, ?string $first, ?string $middle): string
    {
        $first = trim((string) $first);
        $last = trim((string) $last);
        $middle = trim((string) $middle);
        $name = implode(', ', array_filter([$last, $first], fn (string $part) => $part !== ''));

        return trim($name.($middle !== '' ? ' '.mb_strtoupper(mb_substr($middle, 0, 1)).'.' : ''));
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'university_id',
        'email',
        'password',
        'must_change_password',
        'password_changed_at',
        'privacy_consent_at',
        'privacy_consent_version',
        'first_name',
        'last_name',
        'middle_name',
        'gender',
        'academic_section_id',
        'role_id',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Normalize a student ID on the way in, so that no write path can persist
     * a padded, mis-cased or full-width variant behind the validation layer.
     */
    public function setUniversityIdAttribute(mixed $value): void
    {
        $this->attributes['university_id'] = is_string($value)
            ? StudentDataSanitizer::universityId($value)
            : $value;
    }

    /**
     * Normalize an email address on the way in, keeping the unique index on
     * users.email case-insensitive no matter how the address was typed.
     */
    public function setEmailAttribute(mixed $value): void
    {
        $this->attributes['email'] = is_string($value)
            ? StudentDataSanitizer::email($value)
            : $value;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'privacy_consent_at' => 'datetime',
        ];
    }
}
