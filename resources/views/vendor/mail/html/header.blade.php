@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
            @if (file_exists(public_path('/images/logos_escuela/tricolor_fondo_blanco.jpeg')))
                <img src="{{ asset('/images/logos_escuela/tricolor_fondo_blanco.jpeg') }}" class="logo" alt="{{ config('app.name') }}" style="max-height: 25px; width: auto;">
            @else
                {{ $slot }}
            @endif
        </a>
</td>
</tr>
