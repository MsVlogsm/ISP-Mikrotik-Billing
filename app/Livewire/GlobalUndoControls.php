<?php

namespace App\Livewire;

use App\Services\UndoManager;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

class GlobalUndoControls extends Component
{
    public function undo(): void
    {
        $user = Auth::user();

        abort_unless($user, 401);

        try {
            app(UndoManager::class)->undo($user);
            flash()->success('Last change undone.');
            $this->dispatch('global-undo-completed');
        } catch (DomainException $exception) {
            flash()->error($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            flash()->error('Undo was stopped safely. The record may be linked to another operation or may have changed.');
        }
    }

    public function redo(): void
    {
        $user = Auth::user();

        abort_unless($user, 401);

        try {
            app(UndoManager::class)->redo($user);
            flash()->success('Last undone change redone.');
            $this->dispatch('global-undo-completed');
        } catch (DomainException $exception) {
            flash()->error($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            flash()->error('Redo was stopped safely. The record may be linked to another operation or may have changed.');
        }
    }

    public function render(): View
    {
        return view('livewire.global-undo-controls');
    }
}
