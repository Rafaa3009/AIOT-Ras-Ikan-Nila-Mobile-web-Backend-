<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Sistem Monitoring RAS' }} - AIoT RAS</title>

    <meta name="theme-color" content="{{ config('aiot.theme_color') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')

    <script>
        // Init theme immediately to prevent FOUC
        (function() {
            try {
                const saved = localStorage.getItem('theme');
                if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                } else {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.removeAttribute('data-theme');
                }
            } catch (e) {
                console.error('LocalStorage access error:', e);
            }
        })();
    </script>
</head>
<body class="bg-bg text-text min-h-screen flex"
      x-data="{
          mobileOpen: false,
          logoutOpen: false,
          isDark: document.documentElement.classList.contains('dark'),
          toggleTheme() {
              this.isDark = !this.isDark;
              if (this.isDark) {
                  document.documentElement.classList.add('dark');
                  document.documentElement.setAttribute('data-theme', 'dark');
                  try { localStorage.setItem('theme', 'dark'); } catch(e){}
              } else {
                  document.documentElement.classList.remove('dark');
                  document.documentElement.removeAttribute('data-theme');
                  try { localStorage.setItem('theme', 'light'); } catch(e){}
              }
              window.dispatchEvent(new CustomEvent('theme-changed', { detail: { isDark: this.isDark } }));
          },
          notifOpen: false,
          notifications: [],
          unreadCount: 0,
          worstLevel: null,
          notifSeen: [],
          toasts: [],
          toastOverflow: 0,
          baseTitle: null,
          init() {
              this.baseTitle = document.title.replace(/^\(\d+\+?\)\s*/, '');
              this.refreshNotifications(true);
              setInterval(() => {
                  if (!document.hidden) this.refreshNotifications(false);
              }, 30000);
              document.addEventListener('visibilitychange', () => {
                  if (!document.hidden) this.refreshNotifications(false);
              });
          },
          async refreshNotifications(firstLoad) {
              try {
                  const res = await fetch('/api/v1/alerts/recent', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                  if (!res.ok) return;
                  const json = await res.json();
                  const incoming = json.alerts || [];

                  if (!firstLoad) {
                      incoming
                          .filter(item => !this.notifSeen.includes(item.id))
                          .forEach(item => this.pushToast(item));
                  }

                  this.notifSeen = Array.from(new Set(this.notifSeen.concat(incoming.map(item => item.id))));
                  this.notifications = incoming;
                  this.unreadCount = Number(json.unread_count) || 0;
                  this.worstLevel = json.worst_level || null;
                  this.updateTitle();
              } catch (err) {
                  console.error('Gagal memuat peringatan:', err);
              }
          },
          updateTitle() {
              const base = this.baseTitle || document.title.replace(/^\(\d+\+?\)\s*/, '');
              if (this.unreadCount > 0) {
                  document.title = '(' + (this.unreadCount > 99 ? '99+' : this.unreadCount) + ') ' + base;
              } else {
                  document.title = base;
              }
          },
          pushToast(alert) {
              this.toasts.push(alert);

              while (this.toasts.length > 3) {
                  this.toasts.shift();
                  this.toastOverflow += 1;
              }

              if (alert.level !== 'danger') {
                  setTimeout(() => this.dismissToast(alert.id), alert.level === 'warning' ? 8000 : 5000);
              }
          },
          dismissToast(id) {
              this.toasts = this.toasts.filter(item => item.id !== id);
          },
          levelWord(level) {
              return level === 'danger' ? 'Bahaya' : level === 'warning' ? 'Waspada' : 'Pulih';
          }
      }">

    <!-- Backdrop untuk Mobile Drawer -->
    <div x-show="mobileOpen"
         x-transition:enter="transition-opacity ease-linear duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-linear duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-40 app-scrim backdrop-blur-xs md:hidden"
         @click="mobileOpen = false"
         style="display: none;"></div>

    <!-- Sidebar Kiri -->
    <aside id="sidebar"
           :class="mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'"
           :role="mobileOpen ? 'dialog' : null"
           :aria-modal="mobileOpen ? 'true' : null"
           :aria-label="mobileOpen ? 'Menu navigasi' : null"
           class="fixed inset-y-0 left-0 z-50 w-64 md:w-60 bg-surface text-text flex flex-col transition-transform duration-200 ease-in-out border-r border-border">

        <!-- Logo & Branding -->
        <div class="h-16 flex items-center justify-between px-5 border-b border-border">
            <div class="flex items-center gap-2.5">
                <x-logo size="sm" />
                <div>
                    <span class="font-semibold text-base tracking-tight text-text block leading-tight">AIoT RAS</span>
                    <span class="text-xs text-primary font-medium tracking-wide uppercase">Monitoring Kolam</span>
                </div>
            </div>
            <!-- Tombol Tutup Mobile Drawer -->
            <button class="md:hidden inline-flex min-h-11 min-w-11 items-center justify-center text-muted hover:text-text rounded-xl" @click="mobileOpen = false" aria-label="Tutup menu">
                <x-icon name="x" size="w-4 h-4" />
            </button>
        </div>

        <!-- Navigasi Utama -->
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
            <div class="px-3 pb-2 text-xs font-semibold tracking-wider text-muted uppercase">
                Pemantauan
            </div>

            <!-- Dasbor -->
            <a href="{{ route('web.dashboard') }}"
               @if(request()->routeIs('web.dashboard')) aria-current="page" @endif
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.dashboard') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                <x-icon name="home" size="w-4 h-4" />
                <span>Dasbor</span>
            </a>

            <!-- Kolam -->
            <a href="{{ route('web.ponds.index') }}"
               @if(request()->routeIs('web.ponds.*')) aria-current="page" @endif
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.ponds.*') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                <x-icon name="pond" size="w-4 h-4" />
                <span>Kolam</span>
            </a>

            <!-- Riwayat -->
            <a href="{{ route('web.history') }}"
               @if(request()->routeIs('web.history')) aria-current="page" @endif
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.history') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                <x-icon name="history" size="w-4 h-4" />
                <span>Riwayat</span>
            </a>

            <!-- Peringatan -->
            <a href="{{ route('web.alerts.index') }}"
               @if(request()->routeIs('web.alerts.*')) aria-current="page" @endif
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.alerts.*') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                <x-icon name="bell" size="w-4 h-4" />
                <span>Peringatan</span>
            </a>

            @if(auth()->user()?->isAdmin())
                <!-- Menu Khusus Admin -->
                <div class="pt-5 px-3 pb-2 text-xs font-semibold tracking-wider text-muted uppercase">
                    Administrasi
                </div>

                <a href="{{ route('web.admin.ponds.index') }}"
                   @if(request()->routeIs('web.admin.ponds.*')) aria-current="page" @endif
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.admin.ponds.*') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                    <x-icon name="pond" size="w-4 h-4" />
                    <span>Kelola Kolam</span>
                </a>

                <a href="{{ route('web.admin.devices') }}"
                   @if(request()->routeIs('web.admin.devices.*')) aria-current="page" @endif
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.admin.devices.*') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                    <x-icon name="cpu" size="w-4 h-4" />
                    <span>Perangkat</span>
                </a>

                <a href="{{ route('web.admin.thresholds') }}"
                   @if(request()->routeIs('web.admin.thresholds')) aria-current="page" @endif
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.admin.thresholds') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                    <x-icon name="settings" size="w-4 h-4" />
                    <span>Ambang Batas</span>
                </a>

                <a href="{{ route('web.admin.users') }}"
                   @if(request()->routeIs('web.admin.users.*')) aria-current="page" @endif
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition {{ request()->routeIs('web.admin.users.*') ? 'bg-primary text-primary-contrast shadow-2xs font-semibold' : 'text-muted hover:bg-surface-alt hover:text-text' }}">
                    <x-icon name="users" size="w-4 h-4" />
                    <span>Pengguna</span>
                </a>
            @endif
        </nav>

        <!-- Akun & Logout -->
        <div class="p-3 border-t border-border">
            @if(\App\Support\WebPushConfig::configured())
                <div class="mb-2 px-1" data-web-push
                     data-config="{{ json_encode(\App\Support\WebPushConfig::client()) }}"
                     data-register-url="{{ url('/api/v1/push-tokens') }}"
                     data-delete-url="{{ url('/api/v1/push-tokens') }}"
                     data-sw-url="{{ url('/firebase-messaging-sw.js') }}"
                     data-push-state="inactive">
                    <button type="button" data-web-push-toggle aria-pressed="false"
                            class="flex w-full min-h-11 items-center gap-2 rounded-xl border border-border bg-surface-alt px-3 py-2 text-left text-xs font-medium text-text transition hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary">
                        <x-icon name="bell" size="w-4 h-4" class="shrink-0 text-primary" />
                        <span data-web-push-label>Aktifkan notifikasi</span>
                    </button>
                    <p id="web-push-status" data-web-push-status role="status" aria-live="polite" class="mt-1.5 px-1 text-xs text-muted break-words">
                        Notifikasi browser belum aktif.
                    </p>
                </div>
            @endif
            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-surface-alt border border-border">
                <div class="truncate mr-2">
                    <span class="text-xs font-semibold text-text block truncate">{{ auth()->user()?->name }}</span>
                    <span class="text-xs text-primary font-medium uppercase tracking-wider">{{ auth()->user()?->role }}</span>
                </div>
                <form action="{{ route('logout') }}" method="POST" data-logout-form data-submit-feedback aria-busy="false">
                    @csrf
                    <button type="submit" data-logout-confirm-trigger class="inline-flex min-h-11 min-w-11 items-center justify-center text-muted hover:text-danger rounded-xl hover:bg-surface transition" title="Keluar" aria-label="Keluar" @click.prevent="logoutOpen = true">
                        <x-icon name="log-out" size="w-4 h-4" />
                    </button>
                </form>
            </div>
            <div x-show="logoutOpen" x-cloak x-transition.opacity.duration.150ms
                 class="fixed inset-0 z-[70] flex items-center justify-center p-4"
                 role="dialog" aria-modal="true" aria-labelledby="logout-confirm-title" data-logout-confirm-dialog
                 @keydown.escape.window="logoutOpen = false">
                <div class="app-scrim absolute inset-0" @click="logoutOpen = false"></div>
                <div class="relative w-full max-w-sm rounded-2xl border border-border bg-surface p-5 shadow-lg">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-warning/30 bg-warning-bg text-warning">
                            <x-icon name="log-out" size="w-5 h-5" />
                        </span>
                        <div>
                            <h2 id="logout-confirm-title" class="text-base font-semibold text-text">Keluar dari akun?</h2>
                            <p class="mt-2 text-sm text-muted">Sesi pemantauan Anda akan berakhir.</p>
                        </div>
                    </div>
                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" class="inline-flex min-h-11 items-center rounded-xl border border-border bg-surface-alt px-4 text-sm font-medium text-text" @click="logoutOpen = false">Batal</button>
                        <button type="button" data-logout-confirm class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-danger px-4 text-sm font-semibold text-danger-on" @click="$root.querySelector('[data-logout-form]').requestSubmit()">
                            <x-icon name="log-out" size="w-4 h-4" />
                            <span data-logout-confirm-label>Keluar</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </aside>

    <!-- Konten Utama + Topbar -->
    <div class="flex-1 flex flex-col md:pl-60 min-w-0">

        <!-- Bilah Atas (Topbar) -->
        <header class="h-16 bg-surface border-b border-border flex items-center justify-between gap-2 px-4 sm:px-6 sticky top-0 z-30">
            <div class="flex items-center gap-3 min-w-0">
                <!-- Hamburger menu untuk mobile -->
                <button class="md:hidden inline-flex min-h-11 min-w-11 items-center justify-center text-muted hover:text-text rounded-xl hover:bg-surface-alt shrink-0"
                        @click="mobileOpen = true"
                        :aria-expanded="mobileOpen"
                        aria-controls="sidebar"
                        aria-label="Buka menu navigasi">
                    <x-icon name="menu" size="w-4 h-4" />
                </button>
                <h1 class="text-base sm:text-lg font-semibold text-text truncate min-w-0">
                    {{ $header ?? 'Monitoring Kualitas Air' }}
                </h1>
            </div>

            <!-- Aksi Kanan Topbar: Peringatan, Tema & Profil -->
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <!-- Lonceng Peringatan -->
                <div class="relative" @click.outside="notifOpen = false">
                    <button type="button"
                            @click="notifOpen = !notifOpen"
                            :aria-expanded="notifOpen"
                            aria-controls="notif-panel"
                            aria-label="Peringatan belum dibaca"
                            :aria-label="'Peringatan belum dibaca: ' + unreadCount"
                            class="relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl text-muted hover:text-text hover:bg-surface-alt transition focus:outline-none focus:ring-2 focus:ring-primary">
                        <x-icon name="bell" size="w-4 h-4" />
                        <span x-show="unreadCount > 0" x-cloak
                              class="absolute -top-0.5 -right-0.5 min-w-5 h-5 px-1 rounded-full text-xs font-bold flex items-center justify-center"
                              :class="worstLevel === 'danger' ? 'bg-danger text-primary-contrast' : 'bg-warning text-primary-contrast'"
                              x-text="unreadCount > 99 ? '99+' : unreadCount"></span>
                    </button>

                    <div id="notif-panel"
                         x-show="notifOpen"
                         x-cloak
                         x-transition.opacity
                         class="absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] bg-surface border border-border rounded-2xl shadow-lg z-50 overflow-hidden">
                        <div class="px-4 py-3 border-b border-border flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-text">Peringatan Belum Dibaca</span>
                            <span class="text-xs text-muted font-tabular" x-text="unreadCount"></span>
                        </div>

                        <div x-show="notifications.length === 0" class="px-4 py-6 text-center text-xs text-muted">
                            Tidak ada peringatan baru.
                        </div>

                        <ul x-show="notifications.length > 0" class="divide-y divide-border max-h-80 overflow-y-auto">
                            <template x-for="item in notifications" :key="item.id">
                                <li>
                                    <a :href="`/ponds/${item.pond_id}`"
                                       class="flex items-start gap-2.5 px-4 py-3 hover:bg-surface-alt transition">
                                        <span class="mt-0.5 shrink-0"
                                              :class="item.level === 'danger' ? 'text-danger' : 'text-warning'">
                                            <span x-show="item.level === 'danger'"><x-icon name="x-circle" size="w-4 h-4" /></span>
                                            <span x-show="item.level !== 'danger'"><x-icon name="alert-triangle" size="w-4 h-4" /></span>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-xs font-semibold text-text break-words"
                                                  x-show="item.type === 'detection'" x-cloak>
                                                Deteksi kamera:
                                                <span x-text="item.detection_label_name || 'Tidak dikenal'"></span>
                                            </span>
                                            <span class="block text-xs font-semibold text-text break-words"
                                                  x-show="item.type !== 'detection'"
                                                  x-text="item.message"></span>

                                            <span class="mt-1 flex flex-wrap items-center gap-1.5" x-show="item.type === 'detection'" x-cloak>
                                                <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium"
                                                      :class="item.level === 'danger' ? 'bg-danger-bg text-danger-on border-danger' : 'bg-warning-bg text-warning-on border-warning'">
                                                    <span x-show="item.level === 'danger'"><x-icon name="x-circle" size="w-4 h-4" /></span>
                                                    <span x-show="item.level !== 'danger'"><x-icon name="alert-triangle" size="w-4 h-4" /></span>
                                                    <span x-text="levelWord(item.level)"></span>
                                                </span>
                                                <span class="text-xs text-muted">
                                                    <span x-text="item.detection_count ?? 1"></span> ikan
                                                </span>
                                            </span>

                                            <span class="block text-xs text-muted mt-0.5">
                                                <span x-text="item.pond_name"></span> &bull;
                                                <template x-if="item.type === 'detection'">
                                                    <span>
                                                        Terakhir terlihat
                                                        <span x-text="item.detection_last_seen_time"></span> WIB &bull;
                                                        <span x-text="item.detection_last_seen_relative"></span>
                                                    </span>
                                                </template>
                                                <template x-if="item.type !== 'detection'">
                                                    <span>
                                                        <span x-text="item.time"></span> WIB &bull;
                                                        <span x-text="item.relative"></span>
                                                    </span>
                                                </template>
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            </template>
                        </ul>

                        <a href="{{ route('web.alerts.index', ['filter' => 'unread']) }}"
                           class="block px-4 py-3 text-center text-xs font-semibold text-primary border-t border-border hover:bg-surface-alt transition">
                            Lihat semua peringatan
                        </a>
                    </div>
                </div>

                <!-- Tombol Tema Terang / Gelap -->
                <button data-theme-toggle @click="toggleTheme()"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl text-muted hover:text-text hover:bg-surface-alt transition focus:outline-none focus:ring-2 focus:ring-primary"
                        :title="isDark ? 'Ganti ke tema terang' : 'Ganti ke tema gelap'"
                        aria-label="Mode gelap"
                        :aria-pressed="isDark">
                    <span x-show="!isDark"><x-icon name="moon" size="w-4 h-4" /></span>
                    <span x-show="isDark" style="display: none;"><x-icon name="sun" size="w-4 h-4" /></span>
                </button>

                <!-- Info User Topbar -->
                <div class="hidden sm:flex items-center gap-2 pl-2 border-l border-border text-xs min-w-0">
                    <span class="font-medium text-text truncate max-w-[8rem]">{{ auth()->user()?->name }}</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase bg-surface-alt text-primary border border-border">
                        {{ auth()->user()?->role }}
                    </span>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
            @if(session('success'))
            <div role="status" aria-live="polite" data-flash-toast class="mb-5 p-4 rounded-2xl bg-normal-bg border border-normal/30 text-normal-on text-sm flex items-center gap-2">
                    <x-icon name="check-circle" size="w-4 h-4" class="text-normal" />
                <span class="min-w-0 flex-1">{{ session('success') }}</span>
                <button type="button" data-toast-close class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg hover:bg-surface/60" aria-label="Tutup pesan">
                    <x-icon name="x" size="w-4 h-4" />
                </button>
                </div>
            @endif

            @if(session('error'))
                <div role="alert" aria-live="polite" data-flash-toast class="mb-5 p-4 rounded-2xl bg-danger-bg border border-danger/30 text-danger-on text-sm flex items-center gap-2">
                    <x-icon name="alert-triangle" size="w-4 h-4" class="text-danger" />
                    <span class="min-w-0 flex-1">{{ session('error') }}</span>
                    <button type="button" data-toast-close class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg hover:bg-surface/60" aria-label="Tutup pesan">
                        <x-icon name="x" size="w-4 h-4" />
                    </button>
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>

    <!-- Toast peringatan baru: Bahaya tetap sampai ditutup, Waspada 8 detik -->
    <div class="fixed inset-x-4 bottom-4 sm:inset-x-auto sm:right-6 sm:bottom-6 z-[60] flex flex-col gap-2 sm:w-80"
         aria-live="polite" aria-atomic="false">
        <template x-for="item in toasts" :key="item.id">
            <div class="rounded-2xl border shadow-lg p-3 flex items-start gap-2.5"
                 :class="item.level === 'danger' ? 'bg-danger-bg border-danger text-danger-on' : 'bg-warning-bg border-warning text-warning-on'"
                 :role="item.level === 'danger' ? 'alert' : 'status'">
                <span class="mt-0.5 shrink-0" :class="item.level === 'danger' ? 'text-danger' : 'text-warning'">
                    <span x-show="item.level === 'danger'"><x-icon name="x-circle" size="w-4 h-4" /></span>
                    <span x-show="item.level !== 'danger'"><x-icon name="alert-triangle" size="w-4 h-4" /></span>
                </span>

                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold"
                       x-show="item.type !== 'detection'"
                       x-text="levelWord(item.level) + ': ' + item.message"></p>
                    <p class="text-xs font-semibold" x-show="item.type === 'detection'" x-cloak>
                        <span x-text="levelWord(item.level)"></span>: Deteksi kamera &mdash;
                        <span x-text="item.detection_label_name || 'Tidak dikenal'"></span>
                        <span class="font-normal">(<span x-text="item.detection_count ?? 1"></span> ikan)</span>
                    </p>
                    <p class="text-xs opacity-90 mt-0.5">
                        <span x-text="item.pond_name"></span> &bull;
                        <span x-show="item.type !== 'detection'" x-text="item.time"></span>
                        <span x-show="item.type === 'detection'" x-cloak
                              x-text="'Terakhir ' + item.detection_last_seen_time"></span>
                        WIB
                    </p>
                    <p class="mt-1 text-xs opacity-90" x-show="item.type === 'detection'" x-cloak>
                        Dugaan awal, bukan diagnosis. Konfirmasi ke petugas atau ahli.
                    </p>
                    <a :href="`/ponds/${item.pond_id}`" class="inline-block mt-1.5 text-xs font-semibold underline">
                        Lihat kolam
                    </a>
                </div>

                <button type="button" @click="dismissToast(item.id)"
                        class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg hover:bg-surface/60 transition"
                        aria-label="Tutup notifikasi">
                    <x-icon name="x" size="w-4 h-4" />
                </button>
            </div>
        </template>

        <p x-show="toastOverflow > 0" x-cloak
           class="rounded-xl border border-border bg-surface px-3 py-2 text-xs font-medium text-muted shadow-2xs">
            +<span x-text="toastOverflow"></span> peringatan baru lainnya
        </p>
    </div>
    @stack('scripts')
</body>
</html>
