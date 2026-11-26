<?php

use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;

new #[Title("My Todo")]
    class extends Component {
        use \Livewire\WithPagination;
    //
    #[Computed]
    public function todos()
    {
        return Auth::user()
            ->todos()
            ->when($this->search, fn($query) => $query->where('text', 'like', '%' . $this->search . '%'))
            ->latest()
            ->paginate(10);
    }

    public string $newTodo = '';
    public string $search = '';


    public function addTodo()
    {
        $validated = $this->validate([
            'newTodo' => ['required', 'string', 'min:3', 'max:255']
        ]);
        Auth::user()->todos()->create(['text' => $validated['newTodo']]);

        $this->newTodo = '';

        unset($this->todos);
    }

    public function toggle(int $id)
    {
        $todo = Auth::user()->todos()->findOrFail($id);
        $todo->update(['done' => !$todo->done]);

        unset($this->todos);
    }

    public function delete(int $id)
    {
        Auth::user()->todos()->findOrFail($id)->delete();
        unset($this->todos);

    }

    #[Computed]
    public function completedCount()
    {
        return $this->todos->where('done', true)->count();
    }

    public function randomTip()
    {
        return collect([
            'Break big task into smaller tasks',
            'Do the hardest things first',
            'Two minute rule: if it takes under two minutes, do it now',
            'Progress, not perfection'
        ])->random();
    }

    #[Computed]
    public function stats()
    {
        $todos = Auth::user()->todos();
        $total = $todos->count();
        $done = (clone $todos)->where('done', true)->count();

        return [
            'total' => $total,
            'done' => $done,
            'percent' => $total > 0 ? round($done / $total * 100) : 0
        ];
    }

    public function updatedSearch() {
        $this->resetPage();
    }

    public ?int $editingId = null;
    public string $editingText = '';

    public function startEdit(int $id) {
        $todo = Auth::user()->todos()->findOrFail($id);
        $this->editingId = $todo->id;
        $this->editingText = $todo->text;
    }

    public function saveEdit() {
        $validated = $this->validate([
            'editingText' => ['required', 'string', 'min:3', 'max:255']
        ]);

        Auth::user()->todos()->findOrFail($this->editingId)->update(['text' => $validated['editingText']]);
        $this->cancelEdit();
        unset($this->todos);
    }

    public function cancelEdit() {
        $this->editingId = null;
        $this->editingText = '';
    }


};
?>

<div class="mx-auto max-w-xl p-8">
    {{-- Life is available only in the present moment. - Thich Nhat Hanh --}}
    <flux:heading size="xl" class="mb-6">My Todos</flux:heading>

    <flux:text class="mb-6">
        {{ $this->completedCount }} of {{ $this->todos->count()}} completed.
    </flux:text>

    @island
    @placeholder
    <div class="mb-6 h-24 animate-pulse rounded-lg bg-zinc-100 dark:bg-zinc-800"></div>
    @endplaceholder

    <div class="mb-6 grid grid-cols-3 gap-3">
        <div class="rounded-lg border border-zinc-200 p-4 text-center dark:border-zinc-700">
            <flux:heading size="lg">{{ $this->stats['total'] }}</flux:heading>
            <flux:text class="text-zinc-500">Total</flux:text>
        </div>
        <div class="rounded-lg border border-zinc-200 p-4 text-center dark:border-zinc-700">
            <flux:heading size="lg">{{ $this->stats['done'] }}</flux:heading>
            <flux:text class="text-zinc-500">Done</flux:text>
        </div>
        <div class="rounded-lg border border-zinc-200 p-4 text-center dark:border-zinc-700">
            <flux:heading size="lg">{{ $this->stats['percent'] }}</flux:heading>
            <flux:text class="text-zinc-500">Percent</flux:text>
        </div>
    </div>

    @endisland

    @island
    <div class="mb-6 rounded-lg bg-amber-50 p-4 dark:bg-amber-950/30">
        <flux:text class="font-medium">{{ $this->randomTip() }}</flux:text>

        <flux:button class="mt-2" variant="ghost" size="sm" wire:click="$refresh">
            New Tip
        </flux:button>
    </div>
    @endisland


    <form wire:submit="addTodo" class="flex gap-2">
        <flux:input wire:model="newTodo" placeholder="What needs doing?" class="flex-1" />
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="addTodo">
            <span wire:loading.remove wire:target="addTodo">Add</span>
            <span wire:loading wire:target="addTodo">Saving...</span>
        </flux:button>
    </form>
    @error('newTodo')
        <flux:text class="mt-6 text-red-500">{{ $message }}</flux:text>
    @enderror

    <flux:input
    wire:model.live.debounce.300.ms="search"
    placeholder="search todos..."
    class="mt-6"
    icon="magnifying-glass"
    input="search"
    />



    <ul class="mt-6 space-y-2">
        @foreach ($this->todos as $todo)
            <li wire:key="{{ $todo->id }}" wire:transition wire:loading.class="opacity-50"
                class="flex items-center gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">

                <flux:checkbox wire:click="toggle({{ $todo->id }})" :checked="$todo->done" />

                @if ($editingId === $todo->id)
                    <form wire:submit="saveEdit" class="flex flex-1 gap-2">
                        <flux:input wire:model="editingText" class="flex-1" autofocus/>
                        <flux:button type="submit" size="sm" variant="primary">Save</flux:button>
                        <flux:button type="cancel" size="sm" variant="primary" wire:click="cancelEdit">Cancel</flux:button>

                    </form>
                @else
                    <span wire:click="startEdit({{ $todo->id }})"
                        @class(['flex-1 cursor-pointer', 'line-through text-zinc-400' => $todo->done])>
                        {{ $todo->text }}
                    </span>
                @endif

                <flux:button wire:click="delete({{ $todo->id }})" wire:target="delete({{ $todo->id }})"
                    wire:loading.attr="disable" variant="ghost" size="sm" icon="trash" />
            </li>
        @endforeach
    </ul>

    <div class="mt-6">
        {{ $this->todos->links() }}
    </div>
</div>

@script
<script>
    console.log('Total task: ' + $wire.todos.length)
</script>
@endscript

<style>
    li {
        transition: background-color 0.2 ease;
    }

    li:hover {
        background-color: rgba(0, 0, 0, 0.02);
    }
</style>