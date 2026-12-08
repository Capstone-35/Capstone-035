<button type="button"
        data-password-toggle
        aria-label="Tampilkan kata sandi"
        aria-pressed="false"
        title="Tampilkan / sembunyikan kata sandi"
        onclick="(function(btn){var wrap=btn.parentElement;var input=wrap?wrap.querySelector('input'):null;if(!input)return;var show=input.type==='password';input.type=show?'text':'password';btn.setAttribute('aria-pressed',show?'true':'false');btn.setAttribute('aria-label',show?'Sembunyikan kata sandi':'Tampilkan kata sandi');var eyeOpen=btn.querySelector('[data-eye-open]');var eyeOff=btn.querySelector('[data-eye-off]');if(eyeOpen)eyeOpen.classList.toggle('hidden',show);if(eyeOff)eyeOff.classList.toggle('hidden',!show);})(this)"
        class="absolute inset-y-0 right-0 px-3 flex items-center justify-center text-[#6F6259] hover:text-[#3B2A20] transition cursor-pointer focus:outline-none rounded-r-xl">
    <svg data-eye-open xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
    </svg>
    <svg data-eye-off xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 hidden pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
    </svg>
</button>
