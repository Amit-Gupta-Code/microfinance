@props(['label' => null, 'name', 'type' => 'text', 'value' => null, 'help' => null, 'required' => false, 'options' => null, 'placeholder' => null, 'preview' => null, 'money' => false, 'rows' => 3])
@php
$id = 'f_'.str_replace(['[', ']', '.'], '_', $name);
$err = $errors->first(str_replace(['[', ']'], ['.', ''], $name));
$val = old(str_replace(['[', ']'], ['.', ''], $name), $value);
$cls = 'input'.($err ? ' input-error' : '');
@endphp
<div {{ $attributes->only('class')->merge(['class' => '']) }}>
  @if($label)<label for="{{ $id }}" class="label">{{ $label }} @if($required)<span class="text-red-500">*</span>@endif</label>@endif
  @if($type === 'select')
    <select id="{{ $id }}" name="{{ $name }}" class="{{ $cls }}" @required($required) @if($preview) data-preview="{{ $preview }}" @endif {{ $attributes->except('class') }}>
      @if($placeholder !== false)<option value="">{{ $placeholder ?? '— '.__('Select').' —' }}</option>@endif
      @foreach($options ?? [] as $k => $v)<option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $v }}</option>@endforeach
    </select>
  @elseif($type === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" class="{{ $cls }}" @required($required) placeholder="{{ $placeholder }}" @if($preview) data-preview="{{ $preview }}" @endif {{ $attributes->except('class') }}>{{ $val }}</textarea>
  @else
    <div class="relative">
      @if($money)<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center font-semibold text-slate-400">₹</span>@endif
      <input id="{{ $id }}" type="{{ $money ? 'text' : $type }}" name="{{ $name }}" value="{{ $val }}" class="{{ $cls }} {{ $money ? 'num pl-7 text-lg font-semibold' : '' }}" @required($required)
        @if($money) inputmode="decimal" pattern="^\d{1,10}(\.\d{1,2})?$" autocomplete="off" data-money @endif
        placeholder="{{ $placeholder }}" @if($preview) data-preview="{{ $preview }}" @endif {{ $attributes->except('class') }}>
    </div>
  @endif
  @if($help)<p class="help">{{ $help }}</p>@endif
  @if($err)<p class="error">{{ $err }}</p>@endif
</div>
