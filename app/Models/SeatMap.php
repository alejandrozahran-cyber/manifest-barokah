<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Denah duduk satu trip, full custom seperti contoh denah Barokah:
 * DASHBOARD + CO DRIVER | TL | DRIVER di depan, grid kursi bernomor
 * berwarna per rombongan, tabel NO | NAMA, fasilitas bus.
 *
 * Penomoran mengikuti contoh: tiap baris nomor berjalan dari kanan ke
 * kiri (baris pertama bus 50 = [4,3 | 2,1]), baris belakang menyambung
 * penuh (45-50 tampil [50,49,48,47,46,45]).
 */
class SeatMap extends Model
{
    protected $fillable = [
        'trip_id', 'preset', 'total_seats', 'seats_left', 'seats_right',
        'back_row_seats', 'custom_title', 'custom_trip_title', 'custom_trip_subtitle',
        'custom_date_text', 'table_position', 'show_facilities', 'facilities',
        'dashboard_label', 'co_driver_label', 'tl_label', 'driver_label', 'share_token', 'share_expires_at',
    ];

    protected $casts = [
        'show_facilities' => 'boolean',
        'share_expires_at' => 'datetime',
        'total_seats' => 'integer',
        'seats_left' => 'integer',
        'seats_right' => 'integer',
        'back_row_seats' => 'integer',
    ];

    /** Masa berlaku link publik denah sejak dibuat/diperbarui. */
    public const SHARE_DAYS = 30;

    public const MIN_SEATS = 1;

    public const MAX_SEATS = 100;

    // Fasilitas tidak dikarang: denah baru kosong sampai admin mengisi
    // fasilitas bus yang sebenarnya.
    public const DEFAULT_FACILITIES = '';

    /** Palet warna rombongan pastel seperti contoh denah. */
    public const PALETTE = [
        '#FFE699', '#C6EFCE', '#F8BBD0', '#D1C4E9', '#BBDEFB',
        '#FFCC80', '#B2DFDB', '#F0F4C3', '#FFCDD2', '#D7CCC8',
        '#C5CAE9', '#DCEDC8',
    ];

    /**
     * Preset kendaraan. Semua tetap bisa diubah bebas sesudahnya
     * (jumlah 1-100, kiri/kanan lorong, baris belakang).
     */
    public static function presets(): array
    {
        return [
            'bus_besar' => [
                'label' => 'Bus Besar 50 seat (seperti contoh)',
                'total_seats' => 50, 'seats_left' => 2, 'seats_right' => 2, 'back_row_seats' => 6,
            ],
            'bus_medium' => [
                'label' => 'Bus Medium 33 seat',
                'total_seats' => 33, 'seats_left' => 2, 'seats_right' => 2, 'back_row_seats' => 5,
            ],
            'hiace' => [
                'label' => 'Hiace 15 seat',
                'total_seats' => 15, 'seats_left' => 2, 'seats_right' => 1, 'back_row_seats' => 3,
            ],
            'elf' => [
                'label' => 'Elf / Minibus 19 seat',
                'total_seats' => 19, 'seats_left' => 2, 'seats_right' => 1, 'back_row_seats' => 4,
            ],
            'custom' => [
                'label' => 'Custom bebas (1-100 seat)',
                'total_seats' => 50, 'seats_left' => 2, 'seats_right' => 2, 'back_row_seats' => 6,
            ],
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(SeatAssignment::class)->orderBy('seat_number');
    }

    /**
     * Denah trip ini, dibuat otomatis bila belum ada. Kapasitas
     * default mengikuti kuota trip (1-100); kuota 0/belum diatur
     * atau >100 memakai preset bus besar 50.
     */
    public static function forTrip(Trip $trip): self
    {
        $quota = (int) $trip->seat_quota;
        $total = ($quota >= self::MIN_SEATS && $quota <= self::MAX_SEATS) ? $quota : 50;
        try {
            return static::firstOrCreate(
                ['trip_id' => $trip->id],
                [
                    'preset' => $total === 50 ? 'bus_besar' : 'custom',
                    'total_seats' => $total,
                    'seats_left' => 2,
                    'seats_right' => 2,
                    'back_row_seats' => min(6, $total),
                    'facilities' => null,
                    'co_driver_label' => 'CO DRIVER',
                    'tl_label' => 'TL',
                    'driver_label' => 'DRIVER',
                    'share_token' => Str::random(40),
                    'share_expires_at' => now()->addDays(self::SHARE_DAYS),
                ]
            );
        } catch (QueryException $e) {
            // Balapan dua admin membuat denah trip yang sama.
            $existing = static::where('trip_id', $trip->id)->first();
            if ($existing) {
                return $existing;
            }
            throw $e;
        }
    }

    public function ensureShareToken(): string
    {
        if (! $this->share_token) {
            $this->update([
                'share_token' => Str::random(40),
                'share_expires_at' => now()->addDays(self::SHARE_DAYS),
            ]);
        } elseif ($this->shareExpired()) {
            $this->update([
                'share_token' => Str::random(40),
                'share_expires_at' => now()->addDays(self::SHARE_DAYS),
            ]);
        } elseif (! $this->share_expires_at) {
            // Link lama tanpa expiry: masa berlaku dari updated_at + 30
            // hari, minimal 7 hari dari sekarang (masa tenggang).
            $fromUpdated = ($this->updated_at ?? now())->copy()->addDays(self::SHARE_DAYS);
            $grace = now()->addDays(7);
            $this->update(['share_expires_at' => $fromUpdated->greaterThan($grace) ? $fromUpdated : $grace]);
        }

        return $this->share_token;
    }

    /**
     * Perpanjang masa berlaku link publik. Bila link sudah
     * kedaluwarsa, token WAJIB dirotasi: link lama yang pernah
     * tersebar tidak hidup lagi hanya karena editor dibuka/disimpan.
     */
    public function extendShareExpiry(): void
    {
        if ($this->shareExpired() || ! $this->share_token) {
            $this->update([
                'share_token' => Str::random(40),
                'share_expires_at' => now()->addDays(self::SHARE_DAYS),
            ]);

            return;
        }
        $this->update(['share_expires_at' => now()->addDays(self::SHARE_DAYS)]);
    }

    /**
     * Simpan layout secara transaksional: baris denah dikunci,
     * guard shrink dicek ulang di dalam kunci (kursi yang baru
     * ditempati/refund bersamaan tidak terhapus diam-diam), kursi
     * di luar total baru dibersihkan dalam transaksi yang sama.
     */
    public function updateLayout(array $data, bool $confirmShrink): self
    {
        return DB::transaction(function () use ($data, $confirmShrink) {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (isset($data['total_seats'])) {
                $locked->assertLayoutShrink((int) $data['total_seats'], $confirmShrink);
            }
            $locked->update($data);
            $locked->assignments()
                ->where('seat_number', '>', (int) $locked->total_seats)->delete();
            $locked->extendShareExpiry();
            $this->forceFill($locked->getAttributes());

            return $locked;
        });
    }

    public function shareExpired(): bool
    {
        return $this->share_expires_at !== null && $this->share_expires_at->isPast();
    }

    /**
     * URL publik tanpa menulis: token kosong/kedaluwarsa = null.
     * Rotasi/perpanjangan hanya lewat aksi eksplisit (resetShare /
     * membuka editor web), bukan efek samping GET API.
     */
    public function shareUrl(): ?string
    {
        if (! $this->share_token || $this->shareExpired()) {
            return null;
        }

        return route('seat-maps.public', $this->share_token);
    }

    /**
     * Susunan baris kursi untuk ditampilkan, kiri ke kanan.
     * Tiap baris: ['back' => bool, 'left' => [nomor...], 'right' => [nomor...]]
     * Baris belakang menyambung: semua nomor di 'left', 'right' kosong.
     */
    public function rows(): array
    {
        $total = max(self::MIN_SEATS, min(self::MAX_SEATS, (int) $this->total_seats));
        $left = max(0, (int) $this->seats_left);
        $right = max(0, (int) $this->seats_right);
        $perRow = max(1, $left + $right);
        $back = max(0, min((int) $this->back_row_seats, $total));
        $regular = $total - $back;

        $rows = [];
        for ($start = 1; $start <= $regular; $start += $perRow) {
            $numbers = range($start, min($start + $perRow - 1, $regular));
            // Nomor berjalan kanan ke kiri: tampil kiri-ke-kanan = menurun.
            $visual = array_reverse($numbers);
            $rows[] = [
                'back' => false,
                'left' => array_slice($visual, 0, $left),
                'right' => array_slice($visual, $left),
            ];
        }
        if ($back > 0) {
            $rows[] = [
                'back' => true,
                'left' => array_reverse(range($regular + 1, $total)),
                'right' => [],
            ];
        }

        return $rows;
    }

    /** Peta nomor kursi => SeatAssignment (hanya yang pernah diatur). */
    public function assignmentMap(): array
    {
        return $this->assignments->keyBy('seat_number')->all();
    }

    public function assignmentFor(int $seatNumber): ?SeatAssignment
    {
        return $this->assignments->firstWhere('seat_number', $seatNumber);
    }

    /**
     * Atur satu kursi: peserta manifest (yang bayar) dan/atau nama yang
     * duduk. Label/warna yang tidak dikirim (key absen) dipertahankan
     * dari data lama; dikirim kosong eksplisit = label dikosongkan dan
     * warna kembali otomatis per peserta (rombongan satu warna).
     */
    public function assignSeat(int $seatNumber, array $data): SeatAssignment
    {
        if ($seatNumber < 1 || $seatNumber > (int) $this->total_seats) {
            throw ValidationException::withMessages([
                'seat' => 'Kursi '.$seatNumber.' di luar denah (1-'.$this->total_seats.').',
            ]);
        }
        $participantId = ! empty($data['participant_id']) ? (int) $data['participant_id'] : null;
        $occupantName = self::clean($data['occupant_name'] ?? null);

        try {
            return DB::transaction(function () use ($seatNumber, $data, $participantId, $occupantName) {
                // Kunci denah: dua admin mengatur kursi bersamaan tidak
                // saling menimpa diam-diam / tidak melempar 500.
                // Total kursi dicek ulang dari baris terkunci (bukan
                // snapshot model yang mungkin basi).
                $lockedMap = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
                if ($seatNumber < 1 || $seatNumber > (int) $lockedMap->total_seats) {
                    throw ValidationException::withMessages([
                        'seat' => 'Kursi '.$seatNumber.' di luar denah (1-'.$lockedMap->total_seats.'). Muat ulang denah.',
                    ]);
                }
                $existing = $this->assignments()->where('seat_number', $seatNumber)
                    ->lockForUpdate()->first();

                if ($participantId) {
                    $participant = Participant::whereKey($participantId)->lockForUpdate()->first();
                    if (! $participant || (int) $participant->trip_id !== (int) $this->trip_id) {
                        throw ValidationException::withMessages([
                            'participant_id' => 'Peserta bukan dari trip ini.',
                        ]);
                    }
                    if ($participant->isRefunded()) {
                        throw ValidationException::withMessages([
                            'participant_id' => $participant->name.' sudah refund dan tidak bisa ditempatkan di denah.',
                        ]);
                    }
                    $alreadySeated = $this->assignments()
                        ->where('participant_id', $participantId)
                        ->where('seat_number', '!=', $seatNumber)
                        ->count();
                    if ($alreadySeated >= (int) $participant->pax) {
                        throw ValidationException::withMessages([
                            'participant_id' => $participant->name.' hanya '.$participant->pax
                                .' orang dan sudah menempati '.$alreadySeated
                                .' kursi; tidak bisa ditempatkan melebihi jumlah orangnya.',
                        ]);
                    }
                }

                // Menimpa kursi orang lain wajib konfirmasi eksplisit.
                if ($existing && $existing->isOccupied() && empty($data['confirm_overwrite'])) {
                    $sameOccupant = $participantId
                        ? (int) $existing->participant_id === $participantId
                        : ($existing->participant_id === null
                            && $occupantName !== null
                            && $existing->occupant_name === $occupantName);
                    if (! $sameOccupant) {
                        throw ValidationException::withMessages([
                            'seat' => 'Kursi '.$seatNumber.' sudah ditempati '
                                .($existing->displayName() ?? 'peserta lain')
                                .'. Konfirmasi dulu untuk menimpanya (confirm_overwrite).',
                        ]);
                    }
                }

                // Label nomor khusus milik kursi: editor simpel tidak
                // lagi mengirimnya, jadi key absen = pertahankan label
                // lama. Label dikirim kosong eksplisit tetap
                // mengosongkan (kompatibilitas API lama).
                $label = array_key_exists('label', $data)
                    ? self::clean($data['label'])
                    : $existing?->label;
                // Warna: key absen + penghuni yang sama = pertahankan
                // warna kustom lama; peserta beda/baru memakai warna
                // palet otomatis. Warna dikirim kosong eksplisit juga
                // berarti otomatis (perilaku lama).
                if (array_key_exists('color', $data)) {
                    $color = $data['color'] ?: null;
                } elseif ($existing && $participantId
                    && (int) $existing->participant_id === $participantId) {
                    $color = $existing->color;
                } elseif ($existing && ! $participantId
                    && $existing->participant_id === null
                    && $occupantName !== null
                    && $existing->occupant_name === $occupantName) {
                    $color = $existing->color;
                } else {
                    $color = null;
                }
                if (! $color && $participantId) {
                    $color = self::colorForParticipant($participantId);
                }
                $assignment = $this->assignments()->updateOrCreate(
                    ['seat_number' => $seatNumber],
                    [
                        'label' => $label,
                        'participant_id' => $participantId,
                        'occupant_name' => $occupantName,
                        'color' => $color ?: null,
                    ]
                );
                if (! empty($data['apply_color_to_group']) && $participantId && $color) {
                    $this->assignments()
                        ->where('participant_id', $participantId)
                        ->update(['color' => $color]);
                }

                return $assignment->fresh('participant');
            });
        } catch (QueryException $e) {
            // Balapan unik (seat_map_id, seat_number) dari admin lain.
            throw ValidationException::withMessages([
                'seat' => 'Kursi '.$seatNumber.' baru saja diatur admin lain. Muat ulang denah lalu coba lagi.',
            ]);
        }
    }

    /** Kursi terisi di luar jumlah kursi baru (untuk guard mengecilkan layout). */
    public function occupiedBeyond(int $totalSeats): Collection
    {
        return $this->assignments()
            ->where('seat_number', '>', $totalSeats)
            ->with('participant')
            ->get()
            ->filter(fn (SeatAssignment $a) => $a->isOccupied())
            ->values();
    }

    /**
     * Mengecilkan layout tidak boleh menghapus kursi terisi diam-diam:
     * tanpa konfirmasi eksplisit ditolak dengan daftar kursi terdampak.
     */
    public function assertLayoutShrink(int $newTotalSeats, bool $confirmed): void
    {
        if ($newTotalSeats >= (int) $this->total_seats || $confirmed) {
            return;
        }
        $affected = $this->occupiedBeyond($newTotalSeats);
        if ($affected->isNotEmpty()) {
            throw ValidationException::withMessages([
                'total_seats' => 'Mengecilkan denah ke '.$newTotalSeats.' kursi akan mengosongkan kursi terisi: '
                    .$affected->map(fn (SeatAssignment $a) => $a->seat_number.' ('.$a->displayName().')')->implode(', ')
                    .'. Konfirmasi dulu (confirm_shrink) bila memang disengaja.',
            ]);
        }
    }

    /**
     * Pilih kursi untuk satu peserta (alur deposit -> pilih kursi):
     * admin menandai kursi kosong di denah untuk peserta itu, sejumlah
     * pax-nya. Kursi peserta lain / nama manual tidak bisa dipilih dobel.
     * Pilihan baru menggantikan pilihan lama (ganti/lepas kursi).
     */
    public function pickSeatsForParticipant(Participant $participant, array $seatNumbers): void
    {
        if ((int) $participant->trip_id !== (int) $this->trip_id) {
            throw ValidationException::withMessages(['seats' => 'Peserta bukan dari trip ini.']);
        }
        if ($participant->isRefunded()) {
            throw ValidationException::withMessages(['seats' => 'Peserta refund tidak bisa memilih kursi.']);
        }
        $seats = collect($seatNumbers)->map(fn ($n) => (int) $n)->unique()->sort()->values();
        if ($seats->count() > (int) $participant->pax) {
            throw ValidationException::withMessages([
                'seats' => $participant->name.' hanya '.$participant->pax.' orang, kursi yang dipilih tidak boleh lebih dari itu.',
            ]);
        }
        foreach ($seats as $seat) {
            if ($seat < 1 || $seat > (int) $this->total_seats) {
                throw ValidationException::withMessages(['seats' => 'Kursi '.$seat.' di luar denah (1-'.$this->total_seats.').']);
            }
        }
        try {
            DB::transaction(function () use ($participant, $seats) {
                $lockedMap = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
                // Cek ulang di dalam kunci: pax/status refund/total kursi
                // bisa berubah sejak model dimuat (balapan refund/shrink).
                $lockedParticipant = Participant::whereKey($participant->id)
                    ->lockForUpdate()->firstOrFail();
                if ((int) $lockedParticipant->trip_id !== (int) $this->trip_id
                    || $lockedParticipant->isRefunded()) {
                    throw ValidationException::withMessages([
                        'seats' => 'Peserta sudah refund/pindah trip dan tidak bisa memilih kursi.',
                    ]);
                }
                if ($seats->count() > (int) $lockedParticipant->pax) {
                    throw ValidationException::withMessages([
                        'seats' => $lockedParticipant->name.' hanya '.$lockedParticipant->pax
                            .' orang, kursi yang dipilih tidak boleh lebih dari itu.',
                    ]);
                }
                foreach ($seats as $seat) {
                    if ($seat < 1 || $seat > (int) $lockedMap->total_seats) {
                        throw ValidationException::withMessages([
                            'seats' => 'Kursi '.$seat.' di luar denah (1-'.$lockedMap->total_seats.').',
                        ]);
                    }
                }
                $existing = $this->assignments()->lockForUpdate()->get()->keyBy('seat_number');
                foreach ($seats as $seat) {
                    $a = $existing->get($seat);
                    if ($a && $a->isOccupied() && (int) $a->participant_id !== (int) $participant->id) {
                        throw ValidationException::withMessages([
                            'seats' => 'Kursi '.$seat.' sudah dipilih '.($a->displayName() ?? 'peserta lain').', pilih kursi kosong lain.',
                        ]);
                    }
                }
                // Lepas kursi lama peserta ini yang tidak dipilih lagi.
                foreach ($existing->where('participant_id', $participant->id) as $old) {
                    if (! $seats->contains((int) $old->seat_number)) {
                        $this->clearSeat((int) $old->seat_number);
                    }
                }
                foreach ($seats->values() as $i => $seat) {
                    $a = $existing->get($seat);
                    $this->assignments()->updateOrCreate(
                        ['seat_number' => $seat],
                        [
                            'label' => $a?->label,
                            'participant_id' => $participant->id,
                            'occupant_name' => $i > 0 ? $participant->name.' ('.($i + 1).')' : null,
                            'color' => $a?->color ?: self::colorForParticipant($participant->id),
                        ]
                    );
                }
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'seats' => 'Kursi baru saja dipilih admin lain. Muat ulang denah lalu pilih kursi kosong lain.',
            ]);
        }
        $this->load('assignments.participant');
        $participant->load('seatAssignments');
    }

    /** Kosongkan penghuni kursi (label nomor custom tetap dipertahankan bila ada). */
    public function clearSeat(int $seatNumber): void
    {
        DB::transaction(function () use ($seatNumber) {
            $lockedMap = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($seatNumber < 1 || $seatNumber > (int) $lockedMap->total_seats) {
                throw ValidationException::withMessages([
                    'seat' => 'Kursi '.$seatNumber.' di luar denah (1-'.$lockedMap->total_seats.'). Muat ulang denah.',
                ]);
            }
            $assignment = $this->assignments()->where('seat_number', $seatNumber)
                ->lockForUpdate()->first();
            if (! $assignment) {
                return;
            }
            if ($assignment->label) {
                $assignment->update(['participant_id' => null, 'occupant_name' => null, 'color' => null]);
            } else {
                $assignment->delete();
            }
        });
    }

    /** Tukar penghuni dua kursi (pindah ke kursi kosong = tukar dengan kosong). */
    public function swapSeats(int $a, int $b): void
    {
        if ($a === $b) {
            return;
        }
        DB::transaction(function () use ($a, $b) {
            $lockedMap = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            foreach ([$a, $b] as $seat) {
                if ($seat < 1 || $seat > (int) $lockedMap->total_seats) {
                    throw ValidationException::withMessages([
                        'seat' => 'Kursi '.$seat.' di luar denah (1-'.$lockedMap->total_seats.'). Muat ulang denah.',
                    ]);
                }
            }
            $first = $this->assignments()->where('seat_number', $a)->lockForUpdate()->first()
                ?? new SeatAssignment(['seat_map_id' => $this->id, 'seat_number' => $a]);
            $second = $this->assignments()->where('seat_number', $b)->lockForUpdate()->first()
                ?? new SeatAssignment(['seat_map_id' => $this->id, 'seat_number' => $b]);
            $fields = ['participant_id', 'occupant_name', 'color'];
            $temp = $first->only($fields);
            foreach ($fields as $field) {
                $first->{$field} = $second->{$field};
                $second->{$field} = $temp[$field];
            }
            foreach ([$first, $second] as $assignment) {
                if ($assignment->participant_id || $assignment->occupant_name || $assignment->color || $assignment->label) {
                    $assignment->save();
                } elseif ($assignment->exists) {
                    $assignment->delete();
                }
            }
        });
    }

    /**
     * Isi kursi kosong otomatis dari manifest: peserta urut pendaftaran,
     * tiap peserta menempati sejumlah pax kursi, satu warna per rombongan.
     * Kursi yang sudah terisi dan peserta yang sudah dapat kursi dilewati.
     * Mengembalikan jumlah kursi yang baru terisi.
     */
    public function autoFill(): int
    {
        return DB::transaction(function () {
            $lockedMap = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $this->total_seats = $lockedMap->total_seats;
            // Muat ulang di dalam kunci: peserta/kursi basi tidak dipakai.
            $this->unsetRelation('trip');
            $this->unsetRelation('assignments');
            $this->load('trip.participants', 'assignments');
            $occupied = $this->assignments
                ->filter(fn (SeatAssignment $a) => $a->isOccupied())
                ->pluck('seat_number')->all();
            $seatedCount = $this->assignments
                ->whereNotNull('participant_id')
                ->groupBy('participant_id')
                ->map->count();
            $empty = array_values(array_diff(range(1, (int) $this->total_seats), $occupied));

            $filled = 0;
            foreach ($this->trip->participants->where('booking_status', '!=', 'refund') as $participant) {
                $need = (int) $participant->pax - (int) ($seatedCount[$participant->id] ?? 0);
                for ($i = 0; $i < $need && $empty !== []; $i++) {
                    $seat = array_shift($empty);
                    $already = (int) ($seatedCount[$participant->id] ?? 0) + $i;
                    $this->assignSeat($seat, [
                        'participant_id' => $participant->id,
                        'occupant_name' => $already > 0 ? $participant->name.' ('.($already + 1).')' : null,
                        'color' => self::colorForParticipant($participant->id),
                    ]);
                    $filled++;
                }
            }
            $this->load('assignments.participant');

            return $filled;
        });
    }

    /** Kosongkan semua penempatan secara transaksional + kunci denah. */
    public function clearAllAssignments(): void
    {
        DB::transaction(function () {
            static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $this->assignments()->update([
                'participant_id' => null, 'occupant_name' => null, 'color' => null,
            ]);
            $this->assignments()->whereNull('label')->delete();
        });
        $this->unsetRelation('assignments');
    }

    /** Peserta manifest yang belum kebagian kursi penuh (untuk panel editor). */
    public function unseatedParticipants()
    {
        $this->loadMissing('trip.participants', 'assignments');
        $seatedCount = $this->assignments
            ->whereNotNull('participant_id')
            ->groupBy('participant_id')
            ->map->count();

        return $this->trip->participants
            ->where('booking_status', '!=', 'refund')
            ->filter(fn (Participant $p) => (int) ($seatedCount[$p->id] ?? 0) < (int) $p->pax)
            ->values();
    }

    public function occupiedCount(): int
    {
        return $this->assignments->filter(fn (SeatAssignment $a) => $a->isOccupied())->count();
    }

    /** Baris oranye judul trip di denah: custom admin, kosong = 2 kata pertama nama trip. */
    public function tripTitleLine1(): string
    {
        if (trim((string) $this->custom_trip_title) !== '') {
            return trim($this->custom_trip_title);
        }
        $this->loadMissing('trip');
        $words = preg_split('/\s+/', trim($this->trip->name));

        return count($words) > 2 ? implode(' ', array_slice($words, 0, 2)) : $this->trip->name;
    }

    /** Baris hijau judul trip: custom admin, kosong = sisa nama trip / tanggal. */
    public function tripTitleLine2(): string
    {
        if (trim((string) $this->custom_trip_subtitle) !== '') {
            return trim($this->custom_trip_subtitle);
        }
        $this->loadMissing('trip');
        $words = preg_split('/\s+/', trim($this->trip->name));

        return count($words) > 2
            ? implode(' ', array_slice($words, 2))
            : $this->trip->departure_date->translatedFormat('d F Y');
    }

    /** Teks tanggal/kapan di bawah judul trip: custom admin, kosong = tanggal keberangkatan. */
    public function tripDateText(): string
    {
        if (trim((string) $this->custom_date_text) !== '') {
            return trim($this->custom_date_text);
        }
        $this->loadMissing('trip');

        return $this->trip->departure_date->translatedFormat('l, d F Y');
    }

    /** Judul trip satu baris untuk teks WA / judul halaman (mengikuti custom). */
    public function tripTitleText(): string
    {
        $line1 = $this->tripTitleLine1();
        $line2 = $this->tripTitleLine2();

        return trim($line1.($line2 !== '' ? ' '.$line2 : ''));
    }

    /** Daftar fasilitas sebagai array baris. */
    public function facilityList(): array
    {
        return array_values(array_filter(array_map(
            'trim',
            explode("\n", (string) $this->facilities)
        )));
    }

    /** Teks bagikan denah via WhatsApp (link publik + ringkasan kursi). */
    public function shareText(): string
    {
        $this->loadMissing('trip', 'assignments.participant');
        $lines = [
            '*'.($this->custom_title ?: 'DENAH DUDUK').'*',
            $this->tripTitleText(),
            $this->tripDateText(),
        ];
        $lines[] = '';
        if ($this->shareUrl()) {
            $lines[] = 'Lihat denah duduknya di sini:';
            $lines[] = $this->shareUrl();
        } else {
            $lines[] = 'Link denah sudah kedaluwarsa; minta link baru ke admin.';
        }
        $seated = $this->assignments
            ->filter(fn (SeatAssignment $a) => $a->isOccupied())
            ->sortBy('seat_number');
        if ($seated->isNotEmpty()) {
            $lines[] = '';
            foreach ($seated as $assignment) {
                $lines[] = 'Kursi '.$assignment->displayLabel().': '.$assignment->displayName();
            }
        }
        $lines[] = '';
        $lines[] = '— Barokah Tour Indonesia';
        $lines[] = 'Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!';

        return implode("\n", $lines);
    }

    public function shareWaLink(): string
    {
        return 'https://wa.me/?text='.urlencode($this->shareText());
    }

    public static function colorForParticipant(int $participantId): string
    {
        return self::PALETTE[($participantId - 1) % count(self::PALETTE)];
    }

    private static function clean(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
