<fieldset class="reasons">
    <legend>Alasan (wajib)</legend>
    @foreach ($reasons as $code => $label)
        <label class="reason"><input type="radio" name="reason" value="{{ $code }}" required> {{ $label }}</label>
    @endforeach
</fieldset>
<label class="field">
    <span>Catatan (boleh kosong)</span>
    <input class="input" type="text" name="note" maxlength="100" autocomplete="off">
</label>
