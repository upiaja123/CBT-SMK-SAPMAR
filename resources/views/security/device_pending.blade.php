<x-guest-layout>
    <div class="p-6 space-y-5">
        <div class="text-center">
            <div class="mx-auto w-14 h-14 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center mb-3">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
            </div>
            <h2 class="text-lg font-bold text-gray-900">
                {{ $decision === 'DENY_NON_COMPLIANT' ? 'Memerlukan Perangkat Sekolah Terkelola' : 'Perangkat Menunggu Persetujuan Administrator' }}
            </h2>
            <p class="text-sm text-gray-600 mt-1">
                Kebijakan keamanan CBT SAPMAR membatasi akses hanya dari perangkat yang telah diverifikasi oleh sekolah.
            </p>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 text-xs space-y-1">
            <div class="flex justify-between">
                <span class="text-gray-500">ID Perangkat:</span>
                <span class="font-mono font-bold text-gray-900">{{ $device->device_uid }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Sistem & Browser:</span>
                <span class="text-gray-800">{{ $device->device_name }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Status Saat Ini:</span>
                <span class="font-semibold text-amber-700">{{ $device->approval_status }} ({{ $device->compliance_status }})</span>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 bg-green-50 border border-green-200 text-green-700 rounded-xl text-xs">
                {{ session('success') }}
            </div>
        @endif

        <form method="POST" action="{{ route('security.device.request-verification') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Ajukan Permintaan Verifikasi Perangkat ke Administrator</label>
                <textarea name="verification_note" rows="3" required maxlength="500"
                    placeholder="Sebutkan lokasi ruang/lab atau keperluan penggunaan perangkat ini..."
                    class="w-full rounded-xl border-gray-300 text-sm focus:ring-sapta-500 focus:border-sapta-500">{{ old('verification_note', $device->verification_note) }}</textarea>
                @error('verification_note')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="w-full py-2.5 px-4 bg-sapta-700 hover:bg-sapta-800 text-white text-sm font-semibold rounded-xl transition">
                Kirim Permintaan Verifikasi
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="text-center pt-2 border-t border-gray-100">
            @csrf
            <button type="submit" class="text-xs text-gray-500 hover:text-gray-800 underline">
                Keluar dari Sesi Ini
            </button>
        </form>
    </div>
</x-guest-layout>
