<div
    x-data
    x-init="
        const handler = (event) => {
            const target = event.target;
            const editing = target instanceof HTMLElement && (
                target.isContentEditable ||
                target.matches('input, textarea, select') ||
                target.closest('[contenteditable=true]')
            );

            if (editing || !(event.ctrlKey || event.metaKey)) {
                return;
            }

            const key = event.key.toLowerCase();

            if (key === 'z') {
                event.preventDefault();
                event.shiftKey ? $wire.redo() : $wire.undo();
            } else if (key === 'y') {
                event.preventDefault();
                $wire.redo();
            }
        };

        window.addEventListener('keydown', handler);
        return () => window.removeEventListener('keydown', handler);
    "
    class="position-fixed d-flex gap-2"
    style="right: 18px; bottom: 86px; z-index: 1080;"
>
    <button
        type="button"
        wire:click="undo"
        wire:loading.attr="disabled"
        wire:target="undo,redo"
        class="btn btn-sm btn-light border shadow-sm rounded-circle"
        style="width: 38px; height: 38px;"
        title="Undo last change (Ctrl+Z)"
        aria-label="Undo last change"
    >
        <i class="bi bi-arrow-counterclockwise"></i>
    </button>

    <button
        type="button"
        wire:click="redo"
        wire:loading.attr="disabled"
        wire:target="undo,redo"
        class="btn btn-sm btn-light border shadow-sm rounded-circle"
        style="width: 38px; height: 38px;"
        title="Redo last undone change (Ctrl+Y)"
        aria-label="Redo last undone change"
    >
        <i class="bi bi-arrow-clockwise"></i>
    </button>
</div>
