<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UndoManager;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GlobalUndoSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_undo_and_redo_their_latest_safe_change(): void
    {
        $user = User::create([
            'name' => 'Original Name',
            'email' => 'undo-owner@example.test',
            'password' => Hash::make('test-password'),
        ]);

        Auth::guard()->setUser($user);

        $user->name = 'Updated Name';
        $user->save();

        $manager = app(UndoManager::class);

        $manager->undo($user);

        $this->assertSame('Original Name', $user->fresh()->name);

        $manager->redo($user);

        $this->assertSame('Updated Name', $user->fresh()->name);
    }

    public function test_undo_is_blocked_when_the_same_field_has_changed_again(): void
    {
        $user = User::create([
            'name' => 'Original Name',
            'email' => 'undo-conflict@example.test',
            'password' => Hash::make('test-password'),
        ]);

        Auth::guard()->setUser($user);

        $user->name = 'First Change';
        $user->save();

        DB::table('users')->where('id', $user->id)->update([
            'name' => 'Changed by another operation',
        ]);

        try {
            app(UndoManager::class)->undo($user);
            $this->fail('Undo should have refused to overwrite a newer value.');
        } catch (DomainException) {
            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'name' => 'Changed by another operation',
            ]);
        }
    }

    public function test_a_user_cannot_undo_another_users_change(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'undo-owner-only@example.test',
            'password' => Hash::make('test-password'),
        ]);
        $otherUser = User::create([
            'name' => 'Other User',
            'email' => 'undo-other@example.test',
            'password' => Hash::make('test-password'),
        ]);

        Auth::guard()->setUser($owner);
        $owner->name = 'Owner Changed';
        $owner->save();

        Auth::guard()->setUser($otherUser);

        $this->expectException(DomainException::class);
        app(UndoManager::class)->undo($otherUser);
    }

    public function test_sensitive_account_changes_are_not_automatically_undoable(): void
    {
        $user = User::create([
            'name' => 'Sensitive Change',
            'email' => 'undo-sensitive@example.test',
            'password' => Hash::make('test-password'),
        ]);

        Auth::guard()->setUser($user);

        $user->password = Hash::make('new-test-password');
        $user->save();

        $this->expectException(DomainException::class);
        app(UndoManager::class)->undo($user);
    }


    public function test_multiple_undos_are_redone_in_original_change_order(): void
    {
        $user = User::create([
            'name' => 'Original',
            'email' => 'undo-multiple@example.test',
            'password' => Hash::make('test-password'),
        ]);

        Auth::guard()->setUser($user);

        $user->name = 'First Change';
        $user->save();

        request()->attributes->remove('xlink.undo.batch_uuid');

        $user->name = 'Second Change';
        $user->save();

        $manager = app(UndoManager::class);

        $manager->undo($user);
        $manager->undo($user);

        $this->assertSame('Original', $user->fresh()->name);

        $manager->redo($user);
        $this->assertSame('First Change', $user->fresh()->name);

        $manager->redo($user);
        $this->assertSame('Second Change', $user->fresh()->name);
    }

    public function test_a_new_change_discards_the_previous_redo_stack(): void
    {
        $user = User::create([
            'name' => 'Before',
            'email' => 'undo-redo-stack@example.test',
            'password' => Hash::make('test-password'),
        ]);

        Auth::guard()->setUser($user);

        $user->name = 'First';
        $user->save();

        $manager = app(UndoManager::class);
        $manager->undo($user);

        $user->name = 'Second';
        $user->save();

        $this->expectException(DomainException::class);
        $manager->redo($user);
    }
}
