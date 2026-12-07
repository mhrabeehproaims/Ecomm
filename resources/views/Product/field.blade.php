<div class="{{ $column ?? 'col-md-4' }} mb-3" @if(isset($spec)) data-clothing-field="{{ $spec }}" @endif>
    <label for="{{ $name }}" class="form-label">{{ $label }}</label>
    @if(($type ?? '') === 'textarea')
        <textarea class="form-control @error($name) is-invalid @enderror" name="{{ $name }}" id="{{ $name }}" rows="3" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>{{ old($name, $value ?? '') }}</textarea>
    @elseif(isset($options))
        <select class="form-select master-select @error($name) is-invalid @enderror" name="{{ $name }}" id="{{ $name }}" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
            <option value="">Select {{ strtolower($label) }}</option>
            @foreach($options as $id => $text)<option value="{{ $id }}" @selected((string)old($name, $value ?? '') === (string)$id)>{{ $text }}</option>@endforeach
        </select>
    @else
        <input class="form-control @error($name) is-invalid @enderror" type="{{ $type ?? 'text' }}" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $value ?? '') }}" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror @if(($type ?? '') === 'number') min="0" step="{{ $step ?? '0.01' }}" @endif>
    @endif
    @error($name)<small id="{{ $name }}-error" class="text-danger d-block">{{ $message }}</small>@enderror
</div>
