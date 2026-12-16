@extends('layouts.app')

@section('title', strtoupper(auth()->user()->role).' - Informasi Upah')
@section('page-title', strtoupper(auth()->user()->role).' - Informasi Upah')

@section('content')
    <x-page-header
        eyebrow="Penggajian Operasional"
        eyebrow-icon="payments"
        title="Informasi Upah Karyawan"
        subtitle="Kelola catatan upah harian karyawan (nominal ditentukan manual oleh Owner, bukan persentase penjualan)."
    >
        <x-slot:actions>
            <x-badge variant="secondary" icon="info">Input Manual Owner</x-badge>
            <x-button variant="primary" icon="add_circle" :href="route('wages.create', $employeeId ? ['employee_id' => $employeeId] : [])">
                Tambah Upah
            </x-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Filter Karyawan & Status Pembayaran --}}
    <div class="js-card">
        <form method="GET" action="{{ route('wages.index') }}" class="js-filter-bar">
            <div class="js-filter-search">
                <select name="employee_id" aria-label="Pilih karyawan" class="js-select">
                    <option value="">Semua Karyawan</option>
                    @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}" @selected((string) $employeeId === (string) $emp->id)>
                            {{ $emp->name }} ({{ ucfirst($emp->status) }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <select name="payment_status" aria-label="Filter status pembayaran" class="js-select js-select-auto">
                    <option value="">Semua Status Pembayaran</option>
                    <option value="belum_dibayar" @selected($paymentStatus === 'belum_dibayar')>Belum Dibayar</option>
                    <option value="sudah_dibayar" @selected($paymentStatus === 'sudah_dibayar')>Sudah Dibayar</option>
                </select>
            </div>

            <x-button type="submit" variant="secondary" icon="filter_list">Filter</x-button>

            @if (($employeeId !== null && $employeeId !== '') || $paymentStatus !== '')
                <x-button variant="secondary" icon="restart_alt" :href="route('wages.index')">Reset</x-button>
            @endif
        </form>
    </div>

    {{-- 2 Kartu Ringkasan --}}
    <div class="js-grid js-grid-2">
        <x-stat-card
            label="Total Akumulasi Upah"
            :value="'Rp '.number_format($totalWageAmount, 0, ',', '.')"
            :hint="$unpaidWageAmount > 0 ? 'Belum dibayar: Rp '.number_format($unpaidWageAmount, 0, ',', '.') : 'Seluruh upah pada filter telah dibayar'"
            :hint-variant="$unpaidWageAmount > 0 ? 'warning' : 'muted'"
            icon="payments"
            highlight
        />

        <x-stat-card
            label="Jumlah Hari Kerja Tercatat"
            :value="number_format($totalDaysCount, 0, ',', '.').' Hari Kerja'"
            hint="Total catatan kehadiran upah harian"
            icon="event_available"
        />
    </div>

    {{-- Tabel Riwayat Upah --}}
    <div class="js-card js-card-flush">
        @if ($wages->isEmpty())
            <div class="js-p-card">
                <x-empty-state
                    icon="payments"
                    title="Belum ada catatan upah"
                    :description="($employeeId !== null && $employeeId !== '') || $paymentStatus !== ''
                        ? 'Tidak ada catatan upah yang sesuai dengan filter.'
                        : 'Tambahkan catatan upah harian pertama untuk karyawan operasional.'"
                >
                    <x-slot:action>
                        <x-button variant="primary" icon="add_circle" :href="route('wages.create')">Tambah Upah</x-button>
                    </x-slot:action>
                </x-empty-state>
            </div>
        @else
            <x-table>
                <x-slot:head>
                    <tr>
                        <th>Karyawan</th>
                        <th>Tanggal Kerja</th>
                        <th>Keterangan</th>
                        <th>Status Pembayaran</th>
                        <th class="js-text-right">Nominal Upah</th>
                        <th class="js-text-right">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($wages as $wage)
                    <tr>
                        <td>
                            <div class="js-font-bold">{{ $wage->employee?->name ?? '-' }}</div>
                            @if ($wage->recorder)
                                <div class="js-field-help">Dicatat oleh: {{ $wage->recorder->name }}</div>
                            @endif
                        </td>
                        <td>{{ $wage->work_date->format('d M Y') }}</td>
                        <td>{{ $wage->description ?: '-' }}</td>
                        <td>
                            <x-badge :variant="$wage->payment_status === \App\Models\DailyWage::STATUS_PAID ? 'success' : 'warning'">
                                {{ $wage->paymentStatusLabel() }}
                            </x-badge>
                        </td>
                        <td class="js-text-right js-font-bold">
                            Rp {{ number_format((float) $wage->wage_amount, 0, ',', '.') }}
                        </td>
                        <td class="js-text-right">
                            <div class="js-action-group">
                                <x-button
                                    variant="edit"
                                    size="sm"
                                    icon="edit"
                                    :href="route('wages.edit', $wage)"
                                >
                                    Edit
                                </x-button>

                                <x-button
                                    variant="outline-danger"
                                    size="sm"
                                    icon="delete"
                                    data-confirm-delete
                                    :data-action="route('wages.destroy', $wage)"
                                    :data-message="'Apakah Anda yakin ingin menghapus catatan upah '.($wage->employee?->name ?? '').' tanggal '.$wage->work_date->format('d/m/Y').'?'"
                                >
                                    Hapus
                                </x-button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            <div class="js-table-footer">
                <span>
                    Menampilkan {{ $wages->firstItem() }}–{{ $wages->lastItem() }} dari {{ $wages->total() }} catatan upah
                </span>

                @if ($wages->hasPages())
                    <div class="js-pagination">
                        @if ($wages->onFirstPage())
                            <span class="js-page-link is-disabled">&laquo;</span>
                        @else
                            <a href="{{ $wages->previousPageUrl() }}" class="js-page-link">&laquo;</a>
                        @endif

                        @foreach ($wages->getUrlRange(1, $wages->lastPage()) as $page => $url)
                            <a
                                href="{{ $url }}"
                                class="js-page-link {{ $page === $wages->currentPage() ? 'is-active' : '' }}"
                            >
                                {{ $page }}
                            </a>
                        @endforeach

                        @if ($wages->hasMorePages())
                            <a href="{{ $wages->nextPageUrl() }}" class="js-page-link">&raquo;</a>
                        @else
                            <span class="js-page-link is-disabled">&raquo;</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
