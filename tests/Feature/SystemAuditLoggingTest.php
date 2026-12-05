<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SystemAuditLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_model_updates_record_actor_old_and_new_values_and_redact_secrets(): void
    {
        $actor = User::factory()->create([
            'name' => 'Audit Actor',
            'email' => 'audit-actor@example.test',
        ]);

        Auth::guard('web')->setUser($actor);

        $subject = User::factory()->create([
            'name' => 'Before Name',
            'email' => 'audit-subject@example.test',
        ]);

        $subject->name = 'After Name';
        $subject->password = 'new-audit-password';
        $subject->save();

        $activity = Activity::query()
            ->where('log_name', 'audit')
            ->where('subject_type', User::class)
            ->where('subject_id', $subject->id)
            ->where('event', 'updated')
            ->latest('id')
            ->firstOrFail();

        $properties = $activity->properties->toArray();

        $this->assertSame((string) $actor->id, (string) $activity->causer_id);
        $this->assertSame(User::class, $activity->causer_type);
        $this->assertSame('Before Name', data_get($properties, 'old.name'));
        $this->assertSame('After Name', data_get($properties, 'attributes.name'));
        $this->assertSame('[REDACTED]', data_get($properties, 'old.password'));
        $this->assertSame('[REDACTED]', data_get($properties, 'attributes.password'));
        $this->assertSame('Audit Actor', data_get($properties, 'audit.actor.name'));
        $this->assertNotEmpty(data_get($properties, 'audit.request.request_id'));
        $this->assertSame('users', data_get($properties, 'audit.subject.table'));
    }

    public function test_deleted_models_record_the_previous_values_and_actor(): void
    {
        $actor = User::factory()->create([
            'name' => 'Delete Actor',
            'email' => 'delete-actor@example.test',
        ]);

        Auth::guard('web')->setUser($actor);

        $subject = User::factory()->create([
            'name' => 'Deleted Account',
            'email' => 'deleted-account@example.test',
        ]);

        $subjectId = $subject->id;
        $subject->delete();

        $activity = Activity::query()
            ->where('log_name', 'audit')
            ->where('subject_type', User::class)
            ->where('subject_id', $subjectId)
            ->where('event', 'deleted')
            ->latest('id')
            ->firstOrFail();

        $properties = $activity->properties->toArray();

        $this->assertSame('Deleted Account', data_get($properties, 'old.name'));
        $this->assertSame((string) $actor->id, (string) $activity->causer_id);
    }
}
