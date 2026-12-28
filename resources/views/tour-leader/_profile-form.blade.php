{{-- Form profil tour leader: foto, nama, WA, email, pengalaman.
     Dipakai halaman Profil Saya dan edit dari Pantau. --}}
<form method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    <label for="profil-foto-{{ $profileUser->id }}">Foto profil</label>
    <input id="profil-foto-{{ $profileUser->id }}" name="photo" type="file"
           accept="image/jpeg,image/png,image/webp" capture="environment">
    <label for="profil-nama-{{ $profileUser->id }}">Nama</label>
    <input id="profil-nama-{{ $profileUser->id }}" name="name" required maxlength="255"
           value="{{ old('name', $profileUser->name) }}">
    <label for="profil-wa-{{ $profileUser->id }}">Nomor WhatsApp</label>
    <input id="profil-wa-{{ $profileUser->id }}" name="whatsapp" maxlength="20"
           inputmode="tel" placeholder="cth. 081234567890"
           value="{{ old('whatsapp', $profileUser->whatsapp) }}">
    <label for="profil-email-{{ $profileUser->id }}">Email</label>
    <input id="profil-email-{{ $profileUser->id }}" name="email" type="email" maxlength="255"
           placeholder="cth. nama@email.com"
           value="{{ old('email', $profileUser->displayEmail()) }}">
    <label for="profil-pengalaman-{{ $profileUser->id }}">Pengalaman</label>
    <textarea id="profil-pengalaman-{{ $profileUser->id }}" name="experience" rows="3"
              maxlength="2000" placeholder="cth. 5 tahun tour leader Pangalengan, Lembang, Yogyakarta">{{ old('experience', $profileUser->experience) }}</textarea>
    <button class="btn" type="submit" style="margin-top:10px">Simpan Profil</button>
</form>
