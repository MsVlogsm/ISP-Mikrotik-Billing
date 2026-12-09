<?php

namespace App\Livewire;

use App\Models\CustomersInfo;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class EmployeeTaskBoard extends Component
{
    use WithPagination;

    private const STAFF_ROLES = ['Super Admin', 'Admin', 'Manager', 'NOC', 'Support', 'Employee', 'Field Technician', 'Technician', 'Staff', 'Network Engineer', 'Support Agent', 'Billing Officer'];

    private const STATUSES = ['assigned', 'on_the_way', 'reached', 'working', 'need_escalation', 'resolved', 'cancelled'];

    public string $search = '';
    public string $statusFilter = '';
    public string $priorityFilter = '';
    public string $activeTab = 'board';
    public ?int $selectedTaskId = null;

    public string $title = '';
    public string $description = '';
    public string $assignedTo = '';
    public ?string $customerId = null;
    public string $priority = 'normal';
    public ?string $scheduledAt = null;

    public string $updateNote = '';

    public function mount(): void
    {
        $this->authorizeBoard();
    }

    private function authorizeBoard(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(self::STAFF_ROLES), 403);
    }

    private function canManageTasks(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['Super Admin', 'Admin', 'Manager', 'NOC']);
    }

    private function taskForCurrentUser(int $id): EmployeeTask
    {
        $task = EmployeeTask::query()->findOrFail($id);

        abort_unless(
            $this->canManageTasks()
            || (int) $task->assigned_to === (int) auth()->id()
            || (int) $task->created_by === (int) auth()->id(),
            403
        );

        return $task;
    }

    public function createTask(): void
    {
        $this->authorizeBoard();
        abort_unless($this->canManageTasks(), 403);

        $this->customerId = filled($this->customerId) ? $this->customerId : null;
        $this->scheduledAt = filled($this->scheduledAt) ? $this->scheduledAt : null;

        $data = $this->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'assignedTo' => ['required', 'integer', 'exists:users,id'],
            'customerId' => ['nullable', 'integer', 'exists:customers_infos,id'],
            'priority' => ['required', 'in:low,normal,high,urgent'],
            'scheduledAt' => ['nullable', 'date'],
        ]);

        abort_unless(
            User::query()->whereKey($data['assignedTo'])
                ->whereHas('roles', fn ($query) => $query->whereIn('name', self::STAFF_ROLES))
                ->exists(),
            422,
            'Select a user with an employee or staff role.'
        );

        $task = DB::transaction(function () use ($data): EmployeeTask {
            $task = EmployeeTask::query()->create([
                'title' => trim($data['title']),
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'assigned_to' => (int) $data['assignedTo'],
                'customer_id' => filled($data['customerId']) ? (int) $data['customerId'] : null,
                'created_by' => auth()->id(),
                'priority' => $data['priority'],
                'status' => 'assigned',
                'scheduled_at' => filled($data['scheduledAt']) ? $data['scheduledAt'] : null,
            ]);

            EmployeeTaskUpdate::query()->create([
                'employee_task_id' => $task->id,
                'user_id' => auth()->id(),
                'status' => 'assigned',
                'note' => 'Task assigned.',
            ]);

            return $task;
        });

        $this->reset(['title', 'description', 'assignedTo', 'customerId', 'scheduledAt']);
        $this->priority = 'normal';
        $this->selectedTaskId = $task->id;
        session()->flash('task_message', 'Task assigned successfully.');
    }

    public function updateStatus(int $taskId, string $status): void
    {
        $this->authorizeBoard();
        abort_unless(in_array($status, self::STATUSES, true), 422);

        $task = $this->taskForCurrentUser($taskId);
        abort_unless($this->transitionAllowed($task->status, $status), 403, 'This task status transition is not allowed.');

        DB::transaction(function () use ($task, $status): void {
            $now = now();
            $changes = ['status' => $status];

            if ($status === 'working' && ! $task->started_at) {
                $changes['started_at'] = $now;
            }

            if (in_array($status, ['resolved', 'cancelled'], true)) {
                $changes['completed_at'] = $now;
            } elseif ($task->completed_at) {
                $changes['completed_at'] = null;
            }

            $task->update($changes);

            EmployeeTaskUpdate::query()->create([
                'employee_task_id' => $task->id,
                'user_id' => auth()->id(),
                'status' => $status,
                'note' => $this->statusNote($status),
            ]);
        });

        $this->selectedTaskId = $taskId;
    }

    public function addUpdate(int $taskId): void
    {
        $this->authorizeBoard();
        $task = $this->taskForCurrentUser($taskId);

        $data = $this->validate([
            'updateNote' => ['required', 'string', 'min:2', 'max:2000'],
        ]);

        EmployeeTaskUpdate::query()->create([
            'employee_task_id' => $task->id,
            'user_id' => auth()->id(),
            'status' => null,
            'note' => trim($data['updateNote']),
        ]);

        $this->reset('updateNote');
        $this->selectedTaskId = $task->id;
        session()->flash('task_message', 'Task update added.');
    }

    public function updateLocation(float $latitude, float $longitude): void
    {
        $this->authorizeBoard();
        abort_unless($this->selectedTaskId, 422);

        $data = validator(
            ['latitude' => $latitude, 'longitude' => $longitude],
            ['latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180']]
        )->validate();

        $task = $this->taskForCurrentUser($this->selectedTaskId);

        DB::transaction(function () use ($task, $data): void {
            $task->update([
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'location_updated_at' => now(),
            ]);

            EmployeeTaskUpdate::query()->create([
                'employee_task_id' => $task->id,
                'user_id' => auth()->id(),
                'note' => 'GPS location updated.',
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
            ]);
        });
    }

    public function selectTask(int $taskId): void
    {
        $this->authorizeBoard();
        $this->taskForCurrentUser($taskId);
        $this->selectedTaskId = $taskId;
    }

    public function setTab(string $tab): void
    {
        $this->authorizeBoard();
        abort_unless(in_array($tab, ['board', 'updates', 'reports'], true), 422);
        $this->activeTab = $tab;
    }

    public function refreshBoard(): void
    {
        $this->authorizeBoard();
    }

    public function availableNextStatuses(EmployeeTask $task): array
    {
        if ($this->canManageTasks()) {
            return array_values(array_diff(self::STATUSES, [$task->status]));
        }

        return match ($task->status) {
            'assigned' => ['on_the_way', 'need_escalation', 'cancelled'],
            'on_the_way' => ['reached', 'need_escalation', 'cancelled'],
            'reached' => ['working', 'need_escalation', 'cancelled'],
            'working' => ['resolved', 'need_escalation', 'cancelled'],
            'need_escalation' => ['working', 'resolved', 'cancelled'],
            default => [],
        };
    }

    private function transitionAllowed(string $current, string $next): bool
    {
        if ($this->canManageTasks()) {
            return true;
        }

        return in_array($next, $this->availableNextStatuses(new EmployeeTask(['status' => $current])), true);
    }

    private function statusNote(string $status): string
    {
        return match ($status) {
            'on_the_way' => 'Employee is on the way.',
            'reached' => 'Employee reached the location.',
            'working' => 'Work started.',
            'need_escalation' => 'Task needs escalation.',
            'resolved' => 'Task resolved.',
            'cancelled' => 'Task cancelled.',
            default => 'Task status updated.',
        };
    }

    public function render()
    {
        $this->authorizeBoard();

        $query = EmployeeTask::query()->with(['assignee', 'customer', 'creator'])->latest('id');

        if (! $this->canManageTasks()) {
            $query->where(function ($q) {
                $q->where('assigned_to', auth()->id())->orWhere('created_by', auth()->id());
            });
        }

        if ($this->search !== '') {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', '%'.$term.'%')
                    ->orWhere('description', 'like', '%'.$term.'%')
                    ->orWhereHas('customer', fn ($customer) => $customer
                        ->where('customer_name', 'like', '%'.$term.'%')
                        ->orWhere('customer_unique_id', 'like', '%'.$term.'%'))
                    ->orWhereHas('assignee', fn ($assignee) => $assignee->where('name', 'like', '%'.$term.'%'));
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->priorityFilter !== '') {
            $query->where('priority', $this->priorityFilter);
        }

        $scope = EmployeeTask::query();
        if (! $this->canManageTasks()) {
            $scope->where(function ($q) {
                $q->where('assigned_to', auth()->id())->orWhere('created_by', auth()->id());
            });
        }

        $stats = [
            'total' => (clone $scope)->count(),
            'assigned' => (clone $scope)->where('status', 'assigned')->count(),
            'active' => (clone $scope)->whereIn('status', ['on_the_way', 'reached', 'working'])->count(),
            'escalated' => (clone $scope)->where('status', 'need_escalation')->count(),
            'resolved' => (clone $scope)->where('status', 'resolved')->count(),
        ];

        $employees = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', self::STAFF_ROLES))
            ->orderBy('name')
            ->get(['id', 'name']);

        $customers = $this->canManageTasks()
            ? CustomersInfo::query()->orderBy('customer_name')->limit(300)->get(['id', 'customer_unique_id', 'customer_name'])
            : collect();

        $selectedTask = $this->selectedTaskId
            ? EmployeeTask::with(['assignee', 'customer', 'updates.user'])->find($this->selectedTaskId)
            : null;

        if ($selectedTask && ! $this->canManageTasks()
            && (int) $selectedTask->assigned_to !== (int) auth()->id()
            && (int) $selectedTask->created_by !== (int) auth()->id()) {
            $selectedTask = null;
            $this->selectedTaskId = null;
        }

        $recentUpdatesQuery = EmployeeTaskUpdate::with(['task', 'user'])->latest('id');
        if (! $this->canManageTasks()) {
            $recentUpdatesQuery->whereHas('task', fn ($q) => $q
                ->where('assigned_to', auth()->id())
                ->orWhere('created_by', auth()->id()));
        }

        return view('livewire.employee-task-board', [
            'tasks' => $query->paginate(15),
            'stats' => $stats,
            'employees' => $employees,
            'customers' => $customers,
            'selectedTask' => $selectedTask,
            'recentUpdates' => $recentUpdatesQuery->limit(30)->get(),
        ])->layout('layouts.app');
    }
}
