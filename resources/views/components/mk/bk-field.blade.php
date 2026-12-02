@props(['name', 'label', 'type' => 'text', 'required' => false, 'autocomplete' => null])
<div class="field">
    <label for="bk-{{ $name }}">{{ $label }}@if ($required)<span class="req" aria-hidden="true"> *</span>@endif</label>
    <input id="bk-{{ $name }}" class="input" type="{{ $type }}" name="{{ $name }}" value="{{ old($name) }}" @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif @if ($required) required @endif
        @error($name) aria-invalid="true" aria-describedby="bk-{{ $name }}-error" @enderror>
    @error($name)<span class="error" id="bk-{{ $name }}-error">{{ $message }}</span>@enderror
</div>
