<?php
/** @var array $videoEngines */
/** @var array $imageEngines */
/** @var array $tenTools */
/** @var array $packages */
/** @var array $settings */
/** @var ?array $user */

use AmbonAI\Helpers;

$brandName = $settings['brand_name'] ?? 'Amboina Creative';
$bonusRp = Helpers::formatRp((int) ($settings['welcome_bonus_idr'] ?? 5000));
$minPkgPrice = ! empty($packages) ? (int) $packages[0]['price_idr'] : 25000;

$showcaseCards = [
    [
        'cat' => 'presenter',
        'badge' => 'AI Presenter TV',
        'title' => 'Berita Utama Studio Nasional',
        'img' => '/assets/card-presenter.jpg',
        'tool' => 'ai_avatar',
        'engine' => 'selfhosted-lipsync',
        'prompt' => 'Selamat sore pemirsa, inilah laporan berita utama hari ini langsung dari Studio Amboina Creative Kota Ambon.',
    ],
    [
        'cat' => 'cinema',
        'badge' => 'Sinematik Drone',
        'title' => 'Senja Jembatan Merah Putih 4K',
        'img' => '/assets/card-cinema.jpg',
        'tool' => 'text_to_video',
        'engine' => 'selfhosted-video-ai',
        'prompt' => 'Pemandangan drone sinematik Jembatan Merah Putih Ambon saat matahari terbenam, cahaya emas memantul di teluk tenang, gaya film 4K.',
    ],
    [
        'cat' => 'image',
        'badge' => 'Iklan Produk',
        'title' => 'Kopi Rempah Maluku Studio',
        'img' => '/assets/card-ads.jpg',
        'tool' => 'image',
        'engine' => 'selfhosted-sdxl-flux',
        'prompt' => 'Fotografi produk komersial botol kopi rempah Maluku hitam matte di atas batu vulkanik dengan cahaya studio zamrud dramatis, 8K.',
    ],
    [
        'cat' => 'portrait',
        'badge' => 'Potret Editorial',
        'title' => 'Potret Kreator Neon Studio',
        'img' => '/assets/card-portrait.jpg',
        'tool' => 'image',
        'engine' => 'selfhosted-sdxl-flux',
        'prompt' => 'Potret editorial sutradara kreatif muda dengan pencahayaan neon cyan dan amber di studio gelap minimalis, kamera DSLR 8K.',
    ],
];
?>
<div class="khome-root">
    <!-- Top Promo Ribbon -->
    <div class="khome-promo" id="khomePromoBar">
        <div class="khome-promo-inner">
            <span class="khome-promo-spark">✦</span>
            <span>
                <strong>[<?= Helpers::e($brandName) ?> Studio]</strong>
                Daftar gratis dapat bonus kredit <strong><?= $bonusRp ?></strong> • AI Presenter Lip-Sync, Video HD &amp; Suara Indonesia
            </span>
            <a href="<?= $user ? '/topup' : '/register' ?>" class="khome-promo-cta">
                <?= $user ? 'Top-Up Kredit →' : 'Mulai Gratis →' ?>
            </a>
        </div>
        <button type="button" class="khome-promo-close" id="khomePromoClose" aria-label="Tutup banner">×</button>
    </div>

    <div class="khome-shell">
        <!-- Slim Left Icon Sidebar -->
        <aside class="khome-sidebar" aria-label="Navigasi Utama">
            <a href="/" class="khome-logo" title="<?= Helpers::e($brandName) ?>">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 2.2L15.1 8.9L21.8 12L15.1 15.1L12 21.8L8.9 15.1L2.2 12L8.9 8.9L12 2.2Z" stroke="#f59e0b" stroke-width="2" stroke-linejoin="round"/>
                    <circle cx="12" cy="12" r="2.6" fill="#2dd4bf"/>
                </svg>
            </a>

            <nav class="khome-side-nav">
                <a href="/" class="khome-nav-item active" title="Beranda">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>
                    <span>Beranda</span>
                </a>
                <a href="/studio" class="khome-nav-item" title="Buat Video AI">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M10 9.5l5 2.5-5 2.5v-5z" fill="currentColor"/></svg>
                    <span>Studio</span>
                </a>
                <a href="/studio?tab=image" class="khome-nav-item" title="Studio Gambar 4K">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="M21 16l-5-5-6 6-3-3-4 4"/></svg>
                    <span>Gambar</span>
                </a>
                <a href="/studio?tab=voice" class="khome-nav-item" title="AI Voice Indonesia">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0014 0M12 18v3"/></svg>
                    <span>Suara</span>
                </a>
                <a href="/studio?tab=gallery" class="khome-nav-item" title="Galeri Saya">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/></svg>
                    <span>Galeri</span>
                </a>
            </nav>

            <div class="khome-side-bottom">
                <a href="#paket-harga" class="khome-nav-item" title="Paket Harga">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                    <span>Harga</span>
                </a>
                <?php if ($user && ($user['role'] ?? '') === 'admin'): ?>
                    <a href="/admin" class="khome-nav-item" title="Panel Admin" style="color:#fbbf24;">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 01-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09a1.65 1.65 0 00-1-1.51 1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09a1.65 1.65 0 001.51-1 1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                        <span>Admin</span>
                    </a>
                <?php else: ?>
                    <a href="/api/v1/health" target="_blank" class="khome-nav-item" title="Status API Lokal">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M8 9l-3 3 3 3M16 9l3 3-3 3M13 6l-2 12"/></svg>
                        <span>API</span>
                    </a>
                <?php endif; ?>

                <?php if ($user): ?>
                    <a href="/topup" class="khome-user-credit" title="Saldo Kredit: <?= Helpers::formatRp((int) $user['credits_idr']) ?>">
                        <?php if (! empty($user['avatar_url'])): ?>
                            <img src="<?= Helpers::e((string) $user['avatar_url']) ?>" alt="User" class="khome-side-avatar" referrerpolicy="no-referrer">
                        <?php else: ?>
                            <span class="khome-side-avatar-fallback"><?= Helpers::e(strtoupper(substr((string) ($user['name'] ?? 'A'), 0, 1))) ?></span>
                        <?php endif; ?>
                        <span class="khome-credit-mini">⚡<?= number_format((int) round(((int) $user['credits_idr']) / 1000)) ?>k</span>
                    </a>
                    <form method="POST" action="/logout" style="margin:0;">
                        <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                        <button type="submit" class="khome-plan-chip" title="Keluar Akun">Keluar</button>
                    </form>
                <?php else: ?>
                    <a href="/login" class="khome-nav-item" title="Masuk dengan Google / Akun">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0116 0"/></svg>
                        <span>Masuk</span>
                    </a>
                    <a href="/register" class="khome-plan-chip">Mulai<br><?= Helpers::formatRp($minPkgPrice) ?></a>
                <?php endif; ?>
            </div>
        </aside>

        <!-- Main Workspace Canvas -->
        <div class="khome-main">
            <!-- Mobile Compact Header -->
            <div class="khome-mobile-bar">
                <a href="/" class="khome-mobile-brand">
                    <span class="khome-mobile-dot">✦</span>
                    <strong><?= Helpers::e($brandName) ?></strong>
                </a>
                <div style="display:flex;gap:8px;align-items:center;">
                    <?php if ($user): ?>
                        <a href="/topup" class="khome-mobile-pill">⚡ <?= Helpers::formatRp((int) $user['credits_idr']) ?></a>
                        <a href="/studio" class="khome-mobile-cta">Studio</a>
                    <?php else: ?>
                        <a href="/login" class="khome-mobile-pill">Masuk</a>
                        <a href="/register" class="khome-mobile-cta">Daftar</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Centered Ambient Hero + Interactive Prompt Composer -->
            <section class="khome-hero">
                <div class="khome-hero-glow" aria-hidden="true"></div>
                <div class="khome-hero-content">
                    <div class="khome-eyebrow"><?= Helpers::e($brandName) ?></div>
                    <h1 class="khome-headline">Wujudkan ide Anda dalam sekali klik</h1>

                    <!-- Floating Translucent Composer Box -->
                    <form class="khome-composer" id="khomeComposerForm">
                        <div class="khome-frame-row">
                            <label class="khome-frame-slot" title="Unggah foto presenter atau gambar awal">
                                <input type="file" id="khomeImageInput" accept="image/*" hidden>
                                <img id="khomeImagePreview" src="" alt="" class="khome-frame-thumb hidden">
                                <span id="khomeImagePlaceholder" class="khome-frame-placeholder">
                                    <span class="khome-plus">+</span>
                                    <span>Foto / Frame</span>
                                </span>
                            </label>
                            <span class="khome-frame-swap" aria-hidden="true">⇄</span>
                            <a href="/studio?tool=ai_lip_sync" class="khome-frame-slot khome-frame-link" title="Unggah audio atau pakai suara presenter Indonesia">
                                <span class="khome-frame-placeholder">
                                    <span class="khome-plus">🎙</span>
                                    <span>Suara AI</span>
                                </span>
                            </a>
                            <button type="button" id="khomeClearImg" class="khome-clear-btn hidden">Hapus foto</button>
                        </div>

                        <textarea
                            id="khomePrompt"
                            class="khome-textarea"
                            rows="2"
                            placeholder="Tulis naskah berita presenter atau deskripsi adegan video / gambar yang ingin Anda buat..."
                        ></textarea>

                        <div class="khome-toolbar">
                            <div class="khome-toolbar-left">
                                <select id="khomeMode" class="khome-pill-select" aria-label="Mode Pembuatan">
                                    <option value="ai_avatar">🎬 AI Presenter Lip-Sync</option>
                                    <option value="text_to_video">🎥 Video Generation</option>
                                    <option value="image_to_video">🖼️ Foto ke Video</option>
                                    <option value="image">🎨 Gambar AI 4K</option>
                                    <option value="voice">🎙️ Suara Indonesia</option>
                                </select>

                                <select id="khomeEngine" class="khome-pill-select" aria-label="Pilih Mesin AI">
                                    <?php foreach ($videoEngines as $ve): ?>
                                        <option value="<?= Helpers::e($ve['id']) ?>">
                                            <?= Helpers::e($ve['label']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select id="khomeSpec" class="khome-pill-select khome-pill-compact" aria-label="Resolusi dan Durasi">
                                    <option value="720p|10|16:9">720p HD • 10d • 16:9</option>
                                    <option value="1080p|15|16:9">1080p • 15d • 16:9</option>
                                    <option value="720p|30|16:9">720p • 30d • 16:9</option>
                                    <option value="720p|10|9:16">720p • 10d • 9:16</option>
                                </select>
                            </div>

                            <button type="submit" class="khome-generate-btn">
                                Generate
                            </button>
                        </div>
                    </form>
                </div>
            </section>

            <!-- Compact 4-Column Feature Bento Strip -->
            <section class="khome-section">
                <div class="khome-bento">
                    <!-- Spotlight Banner Card -->
                    <a href="/studio?tool=ai_avatar" class="khome-spotlight">
                        <div class="khome-spotlight-bg" style="background-image:url('/assets/card-presenter.jpg');"></div>
                        <div class="khome-spotlight-overlay"></div>
                        <div class="khome-spotlight-body">
                            <div class="khome-spotlight-title">Studio Presenter TV<br>Lip-Sync HD</div>
                            <span class="khome-spotlight-btn">Coba sekarang →</span>
                        </div>
                    </a>

                    <!-- Quick Categories (2x2 Mini Grid like Skills) -->
                    <div class="khome-skills-card">
                        <div class="khome-skills-head">
                            <strong>Kategori Cepat</strong>
                            <a href="/studio">Semua ›</a>
                        </div>
                        <div class="khome-skills-grid">
                            <a href="/studio?tool=ai_avatar" class="khome-skill-item">
                                <img src="/assets/card-presenter.jpg" alt="Berita TV">
                                <span>Berita TV</span>
                            </a>
                            <a href="/studio?tool=text_to_video" class="khome-skill-item">
                                <img src="/assets/card-cinema.jpg" alt="Film">
                                <span>Film &amp; Drone</span>
                            </a>
                            <a href="/studio?tab=image" class="khome-skill-item">
                                <img src="/assets/card-ads.jpg" alt="Iklan">
                                <span>Iklan</span>
                            </a>
                            <a href="/studio?tab=voice" class="khome-skill-item">
                                <img src="/assets/card-portrait.jpg" alt="Suara">
                                <span>Suara ID</span>
                            </a>
                        </div>
                    </div>

                    <!-- Right 2x2 Tool Tiles -->
                    <div class="khome-tools-quad">
                        <a href="/studio?tool=ai_avatar" class="khome-tool-tile">
                            <div class="khome-tile-icon khome-tile-blue"><span>HD</span></div>
                            <div>
                                <div class="khome-tile-title">AI Presenter Lip-Sync <span class="khome-new-tag">BARU</span></div>
                                <div class="khome-tile-sub">Wajah stabil, bibir sinkron &amp; suara Indonesia</div>
                            </div>
                        </a>
                        <a href="/studio?tool=text_to_video" class="khome-tool-tile">
                            <img src="/assets/card-cinema.jpg" alt="Video" class="khome-tile-img">
                            <div>
                                <div class="khome-tile-title">Video Generation</div>
                                <div class="khome-tile-sub">Ubah teks &amp; foto jadi video sinematik</div>
                            </div>
                        </a>
                        <a href="/studio?tab=image" class="khome-tool-tile">
                            <div class="khome-tile-icon khome-tile-purple"><span>4K</span></div>
                            <div>
                                <div class="khome-tile-title">Image Generation</div>
                                <div class="khome-tile-sub">Realistis tajam • FLUX &amp; GPT Image</div>
                            </div>
                        </a>
                        <a href="/studio?tab=voice" class="khome-tool-tile">
                            <img src="/assets/card-portrait.jpg" alt="Voice" class="khome-tile-img">
                            <div>
                                <div class="khome-tile-title">Suara Presenter ID</div>
                                <div class="khome-tile-sub">Audio studio 48kHz gratis &amp; instan</div>
                            </div>
                        </a>
                    </div>
                </div>
            </section>

            <!-- Explore Filter Bar & Visual Showcase Grid -->
            <section class="khome-section">
                <div class="khome-explore-bar">
                    <div class="khome-tabs" id="khomeExploreTabs">
                        <button type="button" class="khome-tab active" data-filter="all">Rekomendasi</button>
                        <button type="button" class="khome-tab" data-filter="presenter">Presenter TV</button>
                        <button type="button" class="khome-tab" data-filter="cinema">Sinematik</button>
                        <button type="button" class="khome-tab" data-filter="image">Gambar 4K</button>
                        <a href="#paket-harga" class="khome-tab">Paket Harga</a>
                    </div>

                    <div class="khome-search-wrap">
                        <input type="text" id="khomeSearchInput" class="khome-search" placeholder="Cari preset prompt...">
                        <a href="<?= $user ? '/studio' : '/login' ?>" class="khome-publish-btn">
                            <?= $user ? '✦ Buka Studio' : 'Masuk Google' ?>
                        </a>
                    </div>
                </div>

                <div class="khome-gallery" id="khomeGalleryGrid">
                    <?php foreach ($showcaseCards as $card): ?>
                        <div class="khome-gallery-card"
                             data-cat="<?= Helpers::e($card['cat']) ?>"
                             data-search="<?= Helpers::e(strtolower($card['title'] . ' ' . $card['badge'] . ' ' . $card['prompt'])) ?>">
                            <img src="<?= Helpers::e($card['img']) ?>" alt="<?= Helpers::e($card['title']) ?>" loading="lazy">
                            <div class="khome-gallery-top">
                                <span class="khome-gallery-play">▶</span>
                                <span class="khome-gallery-badge"><?= Helpers::e($card['badge']) ?></span>
                            </div>
                            <div class="khome-gallery-bottom">
                                <div class="khome-gallery-title"><?= Helpers::e($card['title']) ?></div>
                                <button type="button"
                                        class="khome-try-prompt"
                                        data-prompt="<?= Helpers::e($card['prompt']) ?>"
                                        data-tool="<?= Helpers::e($card['tool']) ?>"
                                        data-engine="<?= Helpers::e($card['engine']) ?>">
                                    Pakai Prompt →
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Compact Clean Dark Credit Packages (No Clutter) -->
            <section class="khome-section" id="paket-harga" style="padding-bottom:36px;">
                <div class="khome-pricing-head">
                    <div>
                        <h2 style="margin:0;font-size:20px;color:#f8fafc;">Paket Kredit Rupiah — Tanpa Langganan</h2>
                        <p style="margin:4px 0 0;font-size:13px;color:#94a3b8;">Top-up via QRIS, OVO &amp; Transfer Bank. Mesin Self-Hosted lokal Rp 0 gratis.</p>
                    </div>
                    <a href="<?= $user ? '/topup' : '/register' ?>" class="khome-publish-btn">
                        <?= $user ? 'Isi Saldo Sekarang →' : 'Daftar & Klaim ' . $bonusRp . ' →' ?>
                    </a>
                </div>

                <div class="khome-pricing-grid">
                    <?php foreach ($packages as $pkg): ?>
                        <div class="khome-price-card <?= ! empty($pkg['is_featured']) ? 'featured' : '' ?>">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                                <strong style="color:#f8fafc;font-size:15px;"><?= Helpers::e((string) $pkg['name']) ?></strong>
                                <?php if (! empty($pkg['badge'])): ?>
                                    <span class="khome-new-tag"><?= Helpers::e((string) $pkg['badge']) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="khome-price-val"><?= Helpers::formatRp((int) $pkg['price_idr']) ?></div>
                            <div style="font-size:12px;color:#fbbf24;font-weight:700;">Saldo Kredit <?= Helpers::formatRp((int) $pkg['credits_idr']) ?></div>
                            <p style="margin:8px 0 14px;font-size:12px;color:#94a3b8;line-height:1.45;"><?= Helpers::e((string) $pkg['tagline']) ?></p>
                            <a href="<?= $user ? '/topup' : '/register' ?>" class="khome-price-btn <?= ! empty($pkg['is_featured']) ? 'primary' : '' ?>">
                                <?= $user ? 'Pilih Paket' : 'Mulai Sekarang' ?>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <footer class="khome-footer">
                <strong><?= Helpers::e($brandName) ?></strong> • Studio Video AI, Presenter Lip-Sync, Gambar 4K &amp; Suara Indonesia
            </footer>
        </div>
    </div>
</div>

<script>
(function () {
  const promoBar = document.getElementById('khomePromoBar');
  document.getElementById('khomePromoClose')?.addEventListener('click', () => {
    promoBar?.classList.add('hidden');
  });

  let attachedImageData = '';
  const imgInput = document.getElementById('khomeImageInput');
  const imgPrev = document.getElementById('khomeImagePreview');
  const imgPh = document.getElementById('khomeImagePlaceholder');
  const clearBtn = document.getElementById('khomeClearImg');

  imgInput?.addEventListener('change', (e) => {
    const f = e.target.files?.[0];
    if (!f) return;
    const reader = new FileReader();
    reader.onload = (ev) => {
      attachedImageData = String(ev.target?.result || '');
      if (imgPrev && imgPh && clearBtn) {
        imgPrev.src = attachedImageData;
        imgPrev.classList.remove('hidden');
        imgPh.classList.add('hidden');
        clearBtn.classList.remove('hidden');
      }
    };
    reader.readAsDataURL(f);
  });

  clearBtn?.addEventListener('click', () => {
    attachedImageData = '';
    if (imgInput) imgInput.value = '';
    imgPrev?.classList.add('hidden');
    imgPh?.classList.remove('hidden');
    clearBtn?.classList.add('hidden');
  });

  // Hand off composer draft directly into /studio
  document.getElementById('khomeComposerForm')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const prompt = (document.getElementById('khomePrompt')?.value || '').trim();
    const mode = document.getElementById('khomeMode')?.value || 'ai_avatar';
    const engine = document.getElementById('khomeEngine')?.value || 'selfhosted-lipsync';
    const spec = (document.getElementById('khomeSpec')?.value || '720p|10|16:9').split('|');

    try {
      sessionStorage.setItem('amboina_home_draft', JSON.stringify({
        prompt,
        mode,
        engine,
        resolution: spec[0] || '720p',
        duration: Number(spec[1] || 10),
        ratio: spec[2] || '16:9',
        imageData: attachedImageData,
      }));
    } catch (_) {}

    if (mode === 'image') {
      window.location.href = '/studio?tab=image';
    } else if (mode === 'voice') {
      window.location.href = '/studio?tab=voice';
    } else {
      window.location.href = '/studio?tool=' + encodeURIComponent(mode);
    }
  });

  // Showcase filter tabs & search
  const cards = Array.from(document.querySelectorAll('#khomeGalleryGrid .khome-gallery-card'));
  let activeFilter = 'all';
  const searchInput = document.getElementById('khomeSearchInput');

  function applyFilter() {
    const q = (searchInput?.value || '').trim().toLowerCase();
    cards.forEach((c) => {
      const cat = c.dataset.cat || '';
      const hay = c.dataset.search || '';
      const matchCat = activeFilter === 'all' || cat === activeFilter || (activeFilter === 'image' && (cat === 'image' || cat === 'portrait'));
      const matchSearch = !q || hay.includes(q);
      c.classList.toggle('hidden', !(matchCat && matchSearch));
    });
  }

  document.querySelectorAll('#khomeExploreTabs button.khome-tab').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#khomeExploreTabs button.khome-tab').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      activeFilter = btn.dataset.filter || 'all';
      applyFilter();
    });
  });
  searchInput?.addEventListener('input', applyFilter);

  // One-click "Pakai Prompt" fills top composer cleanly
  document.querySelectorAll('.khome-try-prompt').forEach((btn) => {
    btn.addEventListener('click', () => {
      const promptEl = document.getElementById('khomePrompt');
      const modeEl = document.getElementById('khomeMode');
      const engEl = document.getElementById('khomeEngine');
      if (promptEl) promptEl.value = btn.dataset.prompt || '';
      if (modeEl && btn.dataset.tool) modeEl.value = btn.dataset.tool;
      if (engEl && btn.dataset.engine && engEl.querySelector('option[value="' + btn.dataset.engine + '"]')) {
        engEl.value = btn.dataset.engine;
      }
      window.scrollTo({ top: 0, behavior: 'smooth' });
      promptEl?.focus();
    });
  });
})();
</script>
