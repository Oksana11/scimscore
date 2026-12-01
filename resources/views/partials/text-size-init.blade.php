{{-- Applies the saved text size before the first paint (no flash). See resources/js/text-size.js. --}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">try{var s=localStorage.getItem('text-size');if(s==='lg'||s==='xl')document.documentElement.dataset.textSize=s}catch(e){}</script>
