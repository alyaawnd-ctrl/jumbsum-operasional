@extends('layouts.app')

@section('title', 'KARYAWAN - Informasi Upah Saya')
@section('page-title', 'KARYAWAN - Informasi Upah Saya')

@section('content')
    <x-page-header
        eyebrow="Informasi Upah Saya"
        eyebrow-icon="payments"
        title="Informasi Upah Saya"
        subtitle="Karyawan hanya dapat melihat informasi upah miliknya sendiri. Tidak tersedia tombol tambah, edit, atau hapus."
    >
        <x-slot:actions>
            <x-badge variant="neutral" icon="lock">Akses: Hanya Baca (Read-Only)</x-badge>
        </x-slot:actions>
    </x-page-header>

    @if (! $employee)
        <div class="js-card">
            <x-empty-state
                icon="link_off"
                title="Akun Belum Terhubung ke Data Karyawan"
                description="Silakan hubungi Admin untuk menautkan akun Anda dengan data karyawan agar riwayat upah pribadi tampil."
            />
        </div>
    @else
        <div class="js-grid js-grid-2">
            <x-stat-card
                label="Total Akumulasi Upah"
                :value="'Rp '.number_format($totalWage, 0, ',', '.')"
                hint="Total upah yang telah ditetapkan Owner"
                icon="payments"
                highlight
            />

            <x-section-card
                title="Keterangan Perhitungan Upah"
                :subtitle="'Total: '.$totalDays.' Hari Kerja Terverifikasi'"
                icon="info"
                icon-variant="secondary"
            >
                <p class="js-m-0 js-text-muted">
                    Nominal upah dihitung secara harian berdasarkan kehadiran kerja pada penugasan event dan ditentukan langsung oleh Owner bisnis JumbSum.
                </p>
            </x-section-card>
        </div>

        <div class="js-card js-card-flush">
            <div class="js-card-header">
                <div class="js-section-header-left">
                    <span class="js-icon-box">
                        <span class="material-symbols-outlined js-icon-18">receipt_long</span>
                    </span>
                    <div>
                        <h3 class="js-section-title">Rincian Kehadiran &amp; Upah Harian</h3>
                        <p class="js-section-subtitle">Riwayat upah pribadi yang tercatat</p>
                    </div>
                </div>
                <x-badge variant="neutral">Read-Only</x-badge>
            </div>

            @if ($wages->isEmpty())
                <div class="js-p-card">
                    <x-empty-state
                        icon="payments"
                        title="Belum ada catatan upah"
                        description="Catatan upah harian Anda akan tampil di sini setelah diinput oleh Owner atau Admin."
                    />
                </div>
            @else
                <x-table>
                    <x-slot:head>
                        <tr>
                            <th>Tanggal Kerja</th>
                            <th>Keterangan</th>
                            <th>Status Pembayaran</th>
                            <th class="js-text-right">Nominal Upah</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($wages as $wage)
                        <tr>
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
                        </tr>
                    @endforeach

                    <x-slot:foot>
                        <tr>
                            <td colspan="3" class="js-text-right js-font-bold">Akumulasi Tercatat:</td>
                            <td class="js-text-right js-font-bold">
                                Rp {{ number_format($totalWage, 0, ',', '.') }}
                            </td>
                        </tr>
                    </x-slot:foot>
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
    @endif
@endsection
