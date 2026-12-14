@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
            @if (\App\Models\Settings::logoFilePath())
                <img src="{{ \App\Models\Settings::absoluteLogoUrl() }}" class="logo" alt="{{ \App\Models\Settings::schoolName(config('app.name')) }}" style="max-height: 28px; width: auto;">
            @else
                {{ $slot }}
            @endif
        </a>
</td>
</tr>
