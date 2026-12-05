<div class="{{ $column ?? 'col-md-4' }} mb-3" @if(isset($spec)) data-clothing-field="{{ $spec }}" @endif>
    <label for="{{ $name }}" class="form-label">{{ $label }}</label>
    @if(($type ?? '') === 'textarea')
        <textarea class="form-control" name="{{ $name }}" id="{{ $name }}" rows="3">{{ old($name, $value ?? '') }}</textarea>
    @elseif(isset($options))
        <select class="form-select master-select" name="{{ $name }}" id="{{ $name }}">
            <option value="">Select {{ strtolower($label) }}</option>
            @foreach($options as $id => $text)<option value="{{ $id }}" @selected((string)old($name, $value ?? '') === (string)$id)>{{ $text }}</option>@endforeach
        </select>
    @else
        <input class="form-control" type="{{ $type ?? 'text' }}" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $value ?? '') }}" @if(($type ?? '') === 'number') min="0" step="{{ $step ?? '0.01' }}" @endif>
    @endif
    @error($name)<small class="text-danger d-block">{{ $message }}</small>@enderror
</div>
