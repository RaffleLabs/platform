@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null])
<div class="field">
    <label for="f-{{ $name }}">{{ $label }}</label>
    <input id="f-{{ $name }}" name="{{ $name }}" type="{{ $type }}" class="input" value="{{ $type === 'password' ? '' : old($name, $value) }}" {{ $attributes }} @error($name) aria-invalid="true" aria-describedby="e-{{ $name }}" @enderror>
    @if ($hint)<span class="mu" style="font-size:12px">{{ $hint }}</span>@endif
    @error($name)<span class="error" id="e-{{ $name }}">{{ $message }}</span>@enderror
</div>
