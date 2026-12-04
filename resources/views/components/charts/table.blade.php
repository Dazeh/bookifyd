{{-- "View as table": every value a chart shows, without hovering. --}}
@props(['rows' => [], 'name' => 'name'])

<details class="group/table mt-3 text-sm">
    <summary class="cursor-pointer select-none text-xs font-medium text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white">View as table</summary>
    <div class="mt-2 max-h-72 overflow-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="w-full text-left">
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($rows as $row)
                    <tr>
                        <td class="px-3 py-1.5 text-zinc-600 dark:text-zinc-300">{{ $row[$name] }}</td>
                        <td class="px-3 py-1.5 text-right font-medium tabular-nums">{{ $row['display'] }}</td>
                        <td class="px-3 py-1.5 text-right text-zinc-500 tabular-nums">{{ $row['detail'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
