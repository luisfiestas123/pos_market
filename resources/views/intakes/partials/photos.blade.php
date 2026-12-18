{{-- Fotos: el navegador las reduce antes de enviarlas, para que suban rápido con datos del celular --}}
<div x-data="photoPicker({{ $max }})">
    <label class="block rounded-xl border border-dashed border-gray-500 p-4 text-center font-medium">Tomar o elegir fotos
        <input type="file" name="photos[]" x-ref="files" accept="image/*" multiple class="sr-only" @change="pick()"></label>
    <p x-show="note" x-cloak class="mt-1 text-sm text-gray-700" x-text="note" aria-live="polite"></p>
    <div class="mt-2 flex flex-wrap gap-2"><template x-for="(f, n) in list" :key="f.url"><span class="relative"><img :src="f.url" alt="" class="h-20 w-20 rounded-lg object-cover"><button type="button" @click="drop(n)" aria-label="Quitar foto" class="absolute -right-2 -top-2 h-7 w-7 rounded-full bg-red-700 text-white">✕</button></span></template></div>
</div>
@once
    <script>
        function photoPicker(max) {
            return {
                list: [], note: '',
                async pick() {
                    const chosen = [...this.$refs.files.files];
                    this.sync(); // mientras se preparan, el formulario conserva las anteriores
                    this.note = 'Preparando fotos…';
                    this.$dispatch('photos-busy', true);
                    for (const file of chosen) {
                        if (this.list.length >= max) break;
                        const small = await this.shrink(file);
                        this.list.push({ file: small, url: URL.createObjectURL(small) });
                    }
                    this.sync();
                    this.$dispatch('photos-busy', false);
                    this.note = this.list.length >= max ? `Máximo ${max} fotos.` : `${this.list.length} ${this.list.length === 1 ? 'foto lista' : 'fotos listas'}. Puedes agregar más.`;
                },
                async shrink(file) {
                    try {
                        const img = await createImageBitmap(file, { imageOrientation: 'from-image' }), k = Math.min(1, 1600 / Math.max(img.width, img.height));
                        const c = document.createElement('canvas');
                        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
                        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                        const blob = await new Promise(done => c.toBlob(done, 'image/jpeg', 0.8));
                        return blob ? new File([blob], 'foto.jpg', { type: 'image/jpeg' }) : file;
                    } catch (e) { return file; }
                },
                drop(n) { URL.revokeObjectURL(this.list[n].url); this.list.splice(n, 1); this.sync(); this.note = ''; },
                sync() { const t = new DataTransfer(); this.list.forEach(f => t.items.add(Alpine.raw(f.file))); this.$refs.files.files = t.files; },
            };
        }
    </script>
@endonce
