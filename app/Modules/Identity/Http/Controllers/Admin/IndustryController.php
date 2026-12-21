<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Industry;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S25 Part A HQ runs the industries people choose from: add, rename, hide or show, and order. A slug is made once from
 * the first name and never changes, so records that use it keep reading correctly after a rename.
 */
class IndustryController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');
        $usage = $this->usage();

        return Inertia::render('admin/industries', [
            'industries' => Industry::orderBy('sort')->orderBy('name')->get()->map(fn (Industry $i): array => [
                'id' => $i->id, 'slug' => $i->slug, 'name' => $i->name, 'active' => $i->active, 'used' => $usage[$i->slug] ?? 0,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:industries,name']],
            ['name.unique' => 'That industry is already on the list.']);
        $base = Str::limit(Str::slug($data['name'], '_'), 36, '');
        $slug = $base;
        for ($n = 2; Industry::where('slug', $slug)->exists(); $n++) {
            $slug = $base.'_'.$n;
        }
        $industry = Industry::create(['slug' => $slug, 'name' => $data['name'], 'active' => true, 'sort' => (int) Industry::where('slug', '!=', 'other')->max('sort') + 1]);
        app(RecordAuditEvent::class)->handle('industry.created', $industry, [], ['name' => $industry->name]);

        return back()->with('success', $industry->name.' added.');
    }

    public function update(Request $request, Industry $industry): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120', 'unique:industries,name,'.$industry->id],
            'active' => ['sometimes', 'boolean'],
            'move' => ['sometimes', 'in:up,down'],
        ], ['name.unique' => 'That industry is already on the list.']);
        $before = $industry->only(['name', 'active']);

        if (isset($data['move'])) {
            $this->move($industry, $data['move']);
        }
        $industry->fill(array_intersect_key($data, ['name' => 1, 'active' => 1]))->save();
        app(RecordAuditEvent::class)->handle('industry.updated', $industry, $before, $industry->only(['name', 'active']));

        return back();
    }

    private function move(Industry $industry, string $direction): void
    {
        $list = Industry::orderBy('sort')->orderBy('name')->get();
        $at = $list->search(fn (Industry $i): bool => $i->id === $industry->id);
        $to = $direction === 'up' ? $at - 1 : $at + 1;
        if ($at === false || $to < 0 || $to >= $list->count()) {
            return;
        }
        $order = $list->pluck('id')->all();
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
        DB::transaction(function () use ($order): void {
            foreach ($order as $i => $id) {
                Industry::whereKey($id)->update(['sort' => $i]);
            }
        });
        $industry->sort = array_search($industry->id, $order, true) ?: 0;
    }

    /** @return array<string, int> How many people and ideas use each industry, so staff see what a hide affects. */
    private function usage(): array
    {
        $counts = [];
        foreach (['profiles' => 'sectors', 'mentor_profiles' => 'sectors'] as $table => $column) {
            foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $json) {
                foreach ((array) json_decode((string) $json, true) as $slug) {
                    if (is_string($slug)) {
                        $counts[$slug] = ($counts[$slug] ?? 0) + 1;
                    }
                }
            }
        }
        foreach (DB::table('ventures')->whereNotNull('sector')->groupBy('sector')->selectRaw('sector, count(*) as n')->pluck('n', 'sector') as $slug => $n) {
            $counts[(string) $slug] = ($counts[(string) $slug] ?? 0) + (int) $n;
        }

        return $counts;
    }
}
