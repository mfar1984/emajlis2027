@props(['name'])
{{-- Lukisan kecil bagi setiap gaya skrin dewan. --}}
@switch($name)
    @case('lampu')
        <svg aria-hidden="true" viewBox="0 0 92 56"><path fill="#1c4036" d="M0 0h92v56H0z"/><path d="M0 8q46 18 92 0" fill="none" stroke="#07120f"/><g fill="#ffd36e"><circle cx="8" cy="11" r="2"/><circle cx="84" cy="11" r="2"/></g><path fill="#fffdf6" d="M10 14h16v18H10zM68 13h16v18H68z"/><path fill="#7fa694" d="M12 16h12v12H12zM70 15h12v12H70z"/><path fill="#fffdf6" d="M31 12h30v37H31z"/><path fill="#e4875e" d="M34 15h24v26H34z"/></svg>
        @break
    @case('songket')
        <svg aria-hidden="true" viewBox="0 0 92 56"><path fill="#d08c76" d="M0 0h92v56H0z"/><path fill="#8f1d3a" d="M34 0h20v44H34z"/><path d="M44 2l8 9-8 9-8-9zM44 22l8 9-8 9-8-9z" fill="none" stroke="#e2b566" stroke-width="1.5"/><path fill="#3a0918" d="M0 43h92v13H0z"/><g fill="#e2b566"><path d="M4 46h14v8H4z"/><path opacity=".5" d="M21 46h14v8H21zM38 46h14v8H38zM55 46h14v8H55zM72 46h14v8H72z"/></g></svg>
        @break
    @case('album')
        <svg aria-hidden="true" viewBox="0 0 92 56"><path fill="#f6cdd3" d="M0 0h92v56H0z"/><path fill="#7a1f3d" d="M9 7h74v42H9z"/><path fill="#fdf8f1" d="M12 10h33v36H12zM47 10h33v36H47z"/><path fill="#c9738b" d="M16 14h20v12H16zM21 29h20v12H21zM53 14h21v24H53z"/></svg>
        @break
@endswitch
