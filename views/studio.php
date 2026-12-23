<?php
/** @var array $user */
/** @var array $videoEngines */
/** @var array $imageEngines */
/** @var array $tenTools */
/** @var array $voices */
/** @var array $elevenVoices */
/** @var bool $elevenConfigured */
/** @var array $voiceClones */
/** @var array $generations */
/** @var bool $ffmpegReady */
/** @var array $selfHostedHealth */
/** @var array $settings */

use AmbonAI\Helpers;
use AmbonAI\Services\ModelCatalog;

$brandName = $settings['brand_name'] ?? 'Ambon Creative';
$initialTool = (string) ($_GET['tool'] ?? 'ai_avatar');
$activeToolObj = $tenTools[5] ?? $tenTools[0];
foreach ($tenTools as $t) {
    if ($t['id'] === $initialTool) {
        $activeToolObj = $t;
        break;
    }
}
$gpuOnline = ! empty($selfHostedHealth['ok']);
$gpuLabel = $gpuOnline ? (string) ($selfHostedHealth['gpu']['gpu_name'] ?? 'GPU Aktif') : ($ffmpegReady ? 'Mode Lokal Siap' : 'Studio Aktif');
?>
<div class="dstudio-page">
    <div class="dstudio-frame">
        <!-- Top Workspace Header Bar -->
        <header class="dstudio-topbar">
            <div class="dstudio-topbar-left">
                <a href="/" class="dstudio-brand-box" title="Kembali ke Beranda">AC</a>
                <div>
                    <div class="dstudio-brand-title"><?= Helpers::e($brandName) ?></div>
                    <div class="dstudio-brand-sub">Studio Kreatif &amp; Produksi AI Multi-Engine</div>
                </div>
            </div>

            <div class="dstudio-topbar-right">
                <span class="dstudio-status-pill <?= $gpuOnline ? 'online' : '' ?>">
                    <span class="dstudio-dot"></span>
                    <span><?= Helpers::e($gpuOnline ? 'Studio Aktif • ' . $gpuLabel : $gpuLabel) ?></span>
                </span>
                <a href="/topup" class="dstudio-credit-btn" title="Top-Up Kredit">
                    <span>⚡</span>
                    <span id="navCreditValue"><?= Helpers::formatRp((int) $user['credits_idr']) ?></span>
                </a>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a href="/admin" class="dstudio-top-btn">Panel Admin</a>
                <?php endif; ?>
                <form method="POST" action="/logout" style="margin:0;">
                    <input type="hidden" name="_token" value="<?= Helpers::e(Helpers::csrfToken()) ?>">
                    <button type="submit" class="dstudio-top-btn danger">Keluar</button>
                </form>
            </div>
        </header>

        <!-- Main Split: Left Sidebar + Center Workspace -->
        <div class="dstudio-body">
            <!-- Left Dark Sidebar -->
            <aside class="dstudio-sidebar">
                <div class="dstudio-side-brand">
                    <span class="dstudio-mini-badge">AC</span>
                    <span style="font-weight:700;font-size:12.5px;color:#e2e8f0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= Helpers::e($brandName) ?></span>
                </div>

                <button type="button" class="dstudio-create-btn studio-tab-trigger" data-panel="video">
                    <span>+</span>
                    <span>Buat Baru</span>
                </button>

                <div class="dstudio-side-group">
                    <button type="button" class="dstudio-side-link studio-tab active" data-panel="video">
                        <span>🎬</span>
                        <span>Video AI</span>
                    </button>
                    <button type="button" class="dstudio-side-link studio-tab" data-panel="image">
                        <span>🎨</span>
                        <span>Gambar AI</span>
                        <span class="dstudio-tag-hot">4K</span>
                    </button>
                    <button type="button" class="dstudio-side-link studio-tab" data-panel="voice">
                        <span>🎙️</span>
                        <span>Audio Studio AI</span>
                        <span class="dstudio-tag-new">NEW</span>
                    </button>
                    <button type="button" class="dstudio-side-link studio-tab" data-panel="gallery">
                        <span>📁</span>
                        <span>Galeri Saya</span>
                        <span class="dstudio-count-pill"><?= count($generations) ?></span>
                    </button>
                </div>

                <div class="dstudio-side-divider"></div>

                <div class="dstudio-side-group">
                    <a href="/" class="dstudio-side-link">
                        <span>🏠</span>
                        <span>Beranda</span>
                    </a>
                    <a href="/topup" class="dstudio-side-link">
                        <span>💳</span>
                        <span>Top-Up Kredit</span>
                    </a>
                    <?php if (($user['role'] ?? '') === 'admin'): ?>
                        <a href="/admin" class="dstudio-side-link">
                            <span>⚙️</span>
                            <span>API &amp; Pengaturan</span>
                            <span class="dstudio-tag-hot">API</span>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Riwayat Generatif (Quick Play & Delete in Studio) -->
                <div class="dstudio-history-wrap">
                    <div class="dstudio-history-head">
                        <span>RIWAYAT GENERATIF</span>
                        <div style="display:flex;gap:6px;align-items:center;">
                            <?php if (! empty($generations)): ?>
                                <button type="button" id="clearHistoryBtn" class="dstudio-history-clear" title="Hapus semua riwayat">🗑 Hapus</button>
                            <?php endif; ?>
                            <button type="button" class="dstudio-history-all studio-tab-trigger" data-panel="gallery">Semua</button>
                        </div>
                    </div>
                    <div class="dstudio-history-list" id="sidebarHistoryList">
                        <?php if (empty($generations)): ?>
                            <div style="font-size:11px;color:#64748b;padding:8px 4px;">Belum ada hasil render.</div>
                        <?php else: ?>
                            <?php foreach (array_slice($generations, 0, 8) as $g): ?>
                                <?php $mUrl = (string) ($g['local_file_url'] ?: $g['result_url'] ?: ''); ?>
                                <div class="dstudio-history-row" data-gen-id="<?= (int) $g['id'] ?>">
                                    <button type="button"
                                            class="dstudio-history-item"
                                            data-media="<?= Helpers::e($mUrl) ?>"
                                            data-cat="<?= Helpers::e((string) $g['category']) ?>"
                                            data-title="<?= Helpers::e(mb_substr((string) $g['prompt'], 0, 60)) ?>">
                                        <span class="dstudio-history-thumb">
                                            <?= $g['category'] === 'image' ? '🖼️' : '▶' ?>
                                        </span>
                                        <span class="dstudio-history-text">
                                            <strong><?= Helpers::e(mb_substr((string) $g['prompt'], 0, 22)) ?>...</strong>
                                            <small><?= Helpers::e((string) $g['status'] === 'completed' ? 'Selesai' : strtoupper((string) $g['status'])) ?></small>
                                        </span>
                                    </button>
                                    <button type="button"
                                            class="dstudio-history-del"
                                            data-id="<?= (int) $g['id'] ?>"
                                            title="Hapus riwayat ini">✕</button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>

            <!-- Center Workspace Canvas -->
            <main class="dstudio-canvas">
                <div class="dstudio-hero-head">
                    <span class="dstudio-eyebrow"><?= Helpers::e(strtoupper($brandName)) ?> STUDIO</span>
                    <h1 class="dstudio-title">Buat apa pun yang Anda bayangkan</h1>

                    <div class="dstudio-mode-pills">
                        <button type="button" class="dstudio-mode-pill studio-tab active" data-panel="video">✦ Hasilkan Video</button>
                        <button type="button" class="dstudio-mode-pill studio-tab" data-panel="image">🎨 Studio Gambar</button>
                        <button type="button" class="dstudio-mode-pill studio-tab" data-panel="voice">🎙️ Suara AI</button>
                        <button type="button" class="dstudio-mode-pill studio-tab" data-panel="gallery">📁 Galeri (<?= count($generations) ?>)</button>
                    </div>
                </div>

                <!-- =========================================================
                     PANEL 1: VIDEO AI & PRESENTER WORKSPACE (SIMPLE & CLEAN)
                     ========================================================= -->
                <div id="panel-video" class="studio-panel">
                    <div class="dstudio-composer-card">
                        <!-- Top Sub-Tabs inside Composer -->
                        <div class="dstudio-inner-tabs">
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                <span class="dstudio-inner-tab active">Studio Video AI</span>
                                <button type="button" class="dstudio-inner-tab studio-tab-trigger" data-panel="image">Gambar AI</button>
                                <button type="button" class="dstudio-inner-tab studio-tab-trigger" data-panel="voice">Audio AI</button>
                                <button type="button" class="dstudio-inner-tab" onclick="document.querySelector('.tool-chip[data-tool=ai_avatar]')?.click()">Avatar AI</button>
                            </div>
                            <button type="button" class="dstudio-pill-shortcut studio-tab-trigger" data-panel="image">
                                🎨 Studio Gambar AI (4K)
                            </button>
                        </div>

                        <!-- 10 Tools Clean 2-Column List (Exact Ruang Produksi Style) -->
                        <div class="dstudio-tools-header">
                            <span>✦ STUDIO 10 FITUR VIDEO AI <?= Helpers::e(strtoupper($brandName)) ?></span>
                            <span id="activeToolTopLabel">Alat Aktif: <?= Helpers::e($activeToolObj['label']) ?> — <?= Helpers::e($activeToolObj['desc']) ?></span>
                        </div>

                        <div class="dstudio-tools-grid" id="tenToolsGrid">
                            <?php foreach ($tenTools as $t): ?>
                                <button type="button"
                                        class="dstudio-tool-btn tool-chip <?= $t['id'] === $initialTool ? 'active' : '' ?>"
                                        data-tool="<?= Helpers::e($t['id']) ?>"
                                        data-label="<?= Helpers::e($t['label']) ?>"
                                        data-desc="<?= Helpers::e($t['desc']) ?>">
                                    <div class="dstudio-tool-name"><?= $t['icon'] ?> <?= Helpers::e($t['label']) ?></div>
                                    <div class="dstudio-tool-desc"><?= Helpers::e($t['desc']) ?></div>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <!-- Prompt + Quick '+' Upload Photo Box -->
                        <div class="dstudio-prompt-box">
                            <label class="dstudio-plus-upload" title="Unggah Foto Sumber / Wajah Presenter">
                                <input type="file" id="videoImageFile" accept="image/*" hidden>
                                <img id="videoImagePreview" src="" alt="Preview" class="dstudio-plus-thumb hidden">
                                <span id="videoPlusIcon" class="dstudio-plus-sign">+</span>
                            </label>
                            <textarea
                                id="videoPrompt"
                                class="dstudio-textarea"
                                rows="3"
                                placeholder="Mulai dengan ide, naskah berita presenter yang akan dibacakan, atau klik tombol + untuk unggah foto presenter..."
                            ></textarea>
                        </div>

                        <div id="videoImagePreviewWrap" class="hidden" style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 10px;margin-bottom:10px;border-radius:10px;background:rgba(16,185,129,0.1);border:1px solid rgba(16,185,129,0.28);font-size:12px;color:#6ee7b7;">
                            <span>✓ Foto presenter / sumber siap dirender</span>
                            <button type="button" id="clearVideoImgBtn" class="dstudio-mini-danger">Hapus Foto</button>
                        </div>

                        <!-- Active Tool Pill + Compact Dropdown Controls (No Clutter!) -->
                        <div class="dstudio-controls-bar">
                            <div class="dstudio-active-pill">
                                <span class="dstudio-active-tag" id="activeToolBadge">✦ <?= Helpers::e(strtoupper($activeToolObj['label'])) ?></span>
                                <span id="activeToolDesc" style="color:#94a3b8;font-size:12px;"><?= Helpers::e($activeToolObj['desc']) ?></span>
                            </div>

                            <div class="dstudio-compact-selects">
                                <select id="videoEngineSelect" class="dstudio-select" title="Pilih Mesin AI">
                                    <?php foreach ($videoEngines as $idx => $eng): ?>
                                        <?php $est5 = ModelCatalog::estimateVideoCost($eng, 5); ?>
                                        <option value="<?= Helpers::e($eng['id']) ?>" <?= $idx === 0 ? 'selected' : '' ?>>
                                            <?= Helpers::e($eng['label']) ?> (<?= $est5 === 0 ? 'Gratis' : Helpers::formatRp($est5) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select id="videoRatio" class="dstudio-select dstudio-select-sm" title="Rasio Aspek">
                                    <option value="16:9">16:9</option>
                                    <option value="9:16">9:16</option>
                                    <option value="1:1">1:1</option>
                                    <option value="4:3">4:3</option>
                                </select>

                                <select id="videoDuration" class="dstudio-select dstudio-select-sm" title="Durasi Video">
                                    <option value="5">5 detik</option>
                                    <option value="10" selected>10 detik</option>
                                    <option value="15">15 detik</option>
                                    <option value="30">30 detik</option>
                                    <option value="60">60 detik</option>
                                </select>

                                <select id="videoResolution" class="dstudio-select dstudio-select-sm" title="Resolusi">
                                    <option value="720p" selected>720p HD</option>
                                    <option value="1080p">1080p FHD</option>
                                    <option value="480p">480p</option>
                                </select>
                            </div>
                        </div>

                        <!-- Presenter Voice, Voice Cloning & Audio Row -->
                        <div class="dstudio-voice-row">
                            <div>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px;">
                                    <label class="dstudio-label" style="margin:0;">SUARA PRESENTER / KLONING SUARA</label>
                                    <button type="button" class="dstudio-mini-clone-btn studio-tab-trigger" data-panel="voice">+ 🧬 Kloning Suara</button>
                                </div>
                                <select id="videoVoiceId" class="dstudio-select" style="width:100%;">
                                    <optgroup id="videoCloneOptgroup" label="🧬 Suara Kloning Saya" <?= empty($voiceClones) ? 'style="display:none;"' : '' ?>>
                                        <?php foreach (($voiceClones ?? []) as $vc): ?>
                                            <option value="clone:<?= (int) $vc['id'] ?>">🧬 [Kloning<?= ! empty($vc['elevenlabs_voice_id']) ? ' ElevenLabs' : '' ?>] <?= Helpers::e((string) $vc['name']) ?> (<?= ($vc['gender'] ?? 'female') === 'male' ? 'Laki-laki' : 'Perempuan' ?>)</option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                    <optgroup label="✨ ElevenLabs Audio Pro (Ultra-Realistis)">
                                        <?php foreach (($elevenVoices ?? []) as $ev): ?>
                                            <option value="<?= Helpers::e($ev['id']) ?>">✨ <?= Helpers::e($ev['name'] . ' — ' . $ev['role']) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                    <optgroup label="🎙️ Presenter Bawaan Indonesia (Gratis)">
                                        <?php foreach ($voices as $v): ?>
                                            <option value="<?= Helpers::e($v['id']) ?>"><?= Helpers::e($v['name'] . ' (' . $v['role'] . ')') ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                </select>
                            </div>
                            <div>
                                <label class="dstudio-label">UPLOAD AUDIO LIP-SYNC LANGSUNG (OPSIONAL)</label>
                                <input type="file" id="videoAudioFile" accept="audio/*" class="dstudio-file-input">
                            </div>
                        </div>

                        <!-- Collapsible Advanced Motion / Camera / Style Controls (Keeps UI Simple!) -->
                        <details class="dstudio-advanced">
                            <summary>⚙ Pengaturan Lanjutan (Kamera, Motion Control, Gaya &amp; Latar)</summary>
                            <div class="dstudio-adv-grid">
                                <div>
                                    <label class="dstudio-label">GERAKAN KAMERA</label>
                                    <select id="videoCamera" class="dstudio-select" style="width:100%;">
                                        <option value="Statis Tripod Studio" selected>Statis Tripod Studio</option>
                                        <option value="Zoom In Perlahan">Zoom In Perlahan</option>
                                        <option value="Zoom Out Reveal">Zoom Out Reveal</option>
                                        <option value="Pan Kiri ke Kanan">Pan Kiri ke Kanan</option>
                                        <option value="Tilt Bawah ke Atas">Tilt Bawah ke Atas</option>
                                        <option value="Drone Aerial Flyover">Drone Aerial Flyover</option>
                                        <option value="Orbit 360 Subjek">Orbit 360° Subjek</option>
                                        <option value="Handheld Liputan">Handheld Liputan</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="dstudio-label">POLA MOTION CONTROL</label>
                                    <select id="motionPreset" class="dstudio-select" style="width:100%;">
                                        <option value="Presenter Berita TV Nasional (Mikro Halus)" selected>Presenter Berita TV Nasional (Mikro Halus)</option>
                                        <option value="Presentasi Studio Berwibawa">Presentasi Studio Berwibawa</option>
                                        <option value="Gestur Tangan Aktif Menjelaskan">Gestur Tangan Aktif</option>
                                        <option value="Menoleh dan Tersenyum ke Kamera">Menoleh &amp; Tersenyum</option>
                                        <option value="Berjalan Pelan Melaporkan">Berjalan Pelan</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="dstudio-label">GAYA VIDEO</label>
                                    <select id="videoStyle" class="dstudio-select" style="width:100%;">
                                        <option value="Siaran Berita TV HD">Siaran Berita TV HD</option>
                                        <option value="Sinematik Film Hollywood">Sinematik Film</option>
                                        <option value="Dokumenter Alam">Dokumenter Alam</option>
                                        <option value="Animasi 3D Modern">Animasi 3D Modern</option>
                                        <option value="Neon Broadcast">Neon Broadcast</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="dstudio-label">LATAR BACKGROUND</label>
                                    <input type="text" id="bgPreset" class="dstudio-input" value="Studio Berita Televisi Modern LED Biru-Merah">
                                </div>
                            </div>
                        </details>

                        <div id="videoAlert" class="hidden" style="margin-top:12px;"></div>

                        <div class="dstudio-submit-row">
                            <span style="font-size:12px;color:#64748b;">
                                Kredit otomatis kembali 100% jika render gagal • Mesin Self-Hosted lokal Rp 0.
                            </span>
                            <button type="button" id="submitVideoBtn" class="dstudio-render-btn">
                                ⚡ Render Video AI HD
                            </button>
                        </div>
                    </div>

                    <!-- Clean Dark Preview Player Stage -->
                    <div class="dstudio-preview-card" id="videoPreviewStage">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                            <strong style="font-size:13.5px;color:#e2e8f0;">📺 Layar Hasil Render Video</strong>
                            <span id="videoStatusBadge" class="dstudio-badge-info">Siap Render</span>
                        </div>
                        <div class="dstudio-player-shell">
                            <video id="resultVideoPlayer" controls playsinline class="hidden" style="width:100%;height:100%;object-fit:contain;"></video>
                            <div id="resultVideoPlaceholder" style="text-align:center;color:#64748b;padding:28px;font-size:13px;">
                                Hasil render MP4 HD akan langsung diputar di sini — atau klik salah satu video di <strong>Riwayat Generatif</strong> sebelah kiri.
                            </div>
                        </div>
                        <div id="videoResultActions" class="hidden" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;">
                            <a id="downloadVideoLink" href="#" download class="dstudio-download-btn">⬇ Unduh MP4 HD</a>
                        </div>
                    </div>
                </div>

                <!-- =========================================================
                     PANEL 2: STUDIO GAMBAR AI 4K (DARK CLEAN)
                     ========================================================= -->
                <div id="panel-image" class="studio-panel hidden">
                    <div class="dstudio-composer-card">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                            <strong style="color:#f8fafc;font-size:15px;">🎨 Studio Gambar AI 4K — <?= Helpers::e($brandName) ?></strong>
                            <div style="display:flex;gap:6px;">
                                <button type="button" class="btn btn-primary btn-sm img-mode-btn" data-mode="text2img">✨ Buat Gambar (Teks)</button>
                                <button type="button" class="btn btn-secondary btn-sm img-mode-btn" data-mode="img2img">🖌️ Edit Foto</button>
                            </div>
                        </div>

                        <div style="margin-bottom:12px;">
                            <label class="dstudio-label">DESKRIPSI GAMBAR (PROMPT)</label>
                            <textarea id="imagePrompt" rows="3" class="dstudio-input" placeholder="Contoh: Presenter wanita Indonesia profesional di studio berita TV modern dengan layar LED biru-merah, fotorealistik 8K..."></textarea>
                        </div>

                        <div id="img2imgRefBox" class="hidden" style="margin-bottom:12px;">
                            <label class="dstudio-label">UNGGAH FOTO REFERENSI (MODE EDIT)</label>
                            <input type="file" id="imageRefFile" accept="image/*" class="dstudio-file-input">
                        </div>

                        <div class="dstudio-adv-grid" style="margin-bottom:12px;">
                            <div>
                                <label class="dstudio-label">MODEL GAMBAR</label>
                                <select id="imageEngineId" class="dstudio-select" style="width:100%;">
                                    <?php foreach ($imageEngines as $ie): ?>
                                        <option value="<?= Helpers::e($ie['id']) ?>">
                                            <?= Helpers::e($ie['label']) ?> (<?= ModelCatalog::estimateImageCost($ie) === 0 ? 'Gratis' : Helpers::formatRp(ModelCatalog::estimateImageCost($ie)) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="dstudio-label">GAYA VISUAL</label>
                                <select id="imageStyle" class="dstudio-select" style="width:100%;">
                                    <option value="Fotorealistik 8K Kamera DSLR">Fotorealistik 8K</option>
                                    <option value="Studio Berita TV Nasional HD">Studio Berita TV</option>
                                    <option value="Sinematik Film Layar Lebar">Sinematik Film</option>
                                    <option value="3D Render Broadcast Premium">3D Render Broadcast</option>
                                    <option value="Desain Poster Promo Acara">Poster Promo</option>
                                </select>
                            </div>
                            <div>
                                <label class="dstudio-label">RASIO ASPEK</label>
                                <select id="imageRatio" class="dstudio-select" style="width:100%;">
                                    <option value="16:9">16:9 (TV / YouTube)</option>
                                    <option value="1:1">1:1 (Square)</option>
                                    <option value="9:16">9:16 (Reels / TikTok)</option>
                                    <option value="4:3">4:3</option>
                                </select>
                            </div>
                            <div>
                                <label class="dstudio-label">RESOLUSI</label>
                                <select id="imageResolution" class="dstudio-select" style="width:100%;">
                                    <option value="2k" selected>2K HD Tajam</option>
                                    <option value="1k">1K Cepat</option>
                                    <option value="4k">4K Ultra HD</option>
                                </select>
                            </div>
                        </div>

                        <input type="hidden" id="imageLighting" value="Studio Softbox Pro">
                        <input type="hidden" id="imageComposition" value="Medium Shot Presenter">
                        <input type="hidden" id="imageNegative" value="blur, distorsi wajah, jari cacat, teks berantakan, watermark">

                        <div id="imageAlert" class="hidden"></div>
                        <div style="display:flex;justify-content:flex-end;">
                            <button type="button" id="submitImageBtn" class="dstudio-render-btn">✨ Hasilkan Gambar HD</button>
                        </div>
                    </div>

                    <div class="dstudio-preview-card">
                        <strong style="font-size:13.5px;color:#e2e8f0;display:block;margin-bottom:10px;">🖼️ Hasil Gambar HD</strong>
                        <div class="dstudio-player-shell">
                            <img id="resultImagePreview" src="" alt="Hasil Gambar" class="hidden" style="width:100%;height:100%;object-fit:contain;">
                            <div id="resultImagePlaceholder" style="color:#64748b;font-size:13px;padding:24px;text-align:center;">
                                Gambar HD Anda akan tampil di sini dan bisa langsung dikirim 1 klik ke Studio Video AI.
                            </div>
                        </div>
                        <div id="imageResultActions" class="hidden" style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;">
                            <a id="downloadImageLink" href="#" download class="dstudio-download-btn">⬇ Unduh Gambar HD</a>
                            <button type="button" id="sendImgToVideoBtn" class="dstudio-render-btn" style="padding:8px 14px;font-size:12.5px;">🎬 Jadikan Foto Video AI</button>
                        </div>
                    </div>
                </div>

                <!-- =========================================================
                     PANEL 3: AUDIO STUDIO AI & VOICE CLONING (KLONING SUARA)
                     ========================================================= -->
                <div id="panel-voice" class="studio-panel hidden">
                    <!-- Voice Cloning Card -->
                    <div class="dstudio-composer-card" style="margin-bottom:16px;border-color:rgba(217,155,56,.35);">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px;">
                            <div>
                                <strong style="color:#f8fafc;font-size:15px;">🧬 Kloning Suara AI (Voice Cloning untuk Video &amp; Berita)</strong>
                                <div style="font-size:12px;color:#94a3b8;margin-top:2px;">Unggah rekaman suara asli 5–30 detik (MP3/WAV/M4A). AI meniru warna suara &amp; pitch Anda dengan pelafalan Bahasa Indonesia jernih.</div>
                            </div>
                            <span class="dstudio-tag-hot">ZERO-SHOT</span>
                        </div>
                        <div class="dstudio-adv-grid" style="margin-bottom:12px;">
                            <div>
                                <label class="dstudio-label">NAMA PROFIL SUARA</label>
                                <input type="text" id="cloneVoiceName" class="dstudio-input" placeholder="Mis: Suara Presenter Saya / Pak Budi">
                            </div>
                            <div>
                                <label class="dstudio-label">KARAKTER GENDER SUARA</label>
                                <select id="cloneVoiceGender" class="dstudio-select" style="width:100%;">
                                    <option value="female">Perempuan (Timbre Wanita)</option>
                                    <option value="male">Laki-laki (Timbre Pria)</option>
                                </select>
                            </div>
                            <div style="grid-column:span 2;">
                                <label class="dstudio-label">UNGGAH SAMPEL SUARA ASLI (5–30 DETIK • MP3 / WAV / M4A / OGG)</label>
                                <input type="file" id="cloneVoiceFile" accept="audio/*" class="dstudio-file-input">
                            </div>
                        </div>
                        <div id="cloneVoiceAlert" class="hidden" style="margin-bottom:10px;"></div>
                        <button type="button" id="saveCloneVoiceBtn" class="dstudio-render-btn">🧬 Simpan &amp; Aktifkan Kloning Suara</button>

                        <!-- Saved Cloned Voices List -->
                        <div id="voiceClonesList" style="margin-top:14px;display:flex;flex-direction:column;gap:8px;">
                            <?php foreach (($voiceClones ?? []) as $vc): ?>
                                <div class="dstudio-clone-item" data-clone-id="<?= (int) $vc['id'] ?>">
                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                                        <div>
                                            <strong style="color:#f8fafc;font-size:13px;">🧬 <?= Helpers::e((string) $vc['name']) ?></strong>
                                            <span style="font-size:11px;color:#94a3b8;margin-left:6px;">(<?= ($vc['gender'] ?? 'female') === 'male' ? 'Laki-laki' : 'Perempuan' ?>)</span>
                                        </div>
                                        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                            <audio src="<?= Helpers::e((string) $vc['sample_url']) ?>" controls style="height:28px;max-width:190px;"></audio>
                                            <button type="button" class="dstudio-download-btn use-clone-video-btn" data-clone-id="<?= (int) $vc['id'] ?>" style="padding:5px 10px;font-size:11.5px;">🎬 Pakai di Video AI</button>
                                            <button type="button" class="dstudio-mini-danger del-clone-btn" data-clone-id="<?= (int) $vc['id'] ?>">🗑 Hapus</button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="dstudio-composer-card">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
                            <strong style="color:#f8fafc;font-size:15px;">🎙️ Audio Studio AI — ElevenLabs Pro &amp; Suara Indonesia</strong>
                            <div style="display:flex;gap:6px;align-items:center;">
                                <span class="dstudio-tag-hot" style="<?= ! empty($elevenConfigured) ? 'background:rgba(16,185,129,.2);color:#6ee7b7;border-color:rgba(16,185,129,.4);' : '' ?>">
                                    <?= ! empty($elevenConfigured) ? '✨ ElevenLabs Aktif' : '✨ ElevenLabs (Isi Key di /admin)' ?>
                                </span>
                                <span class="dstudio-tag-new">48 kHz Stereo</span>
                            </div>
                        </div>
                        <div style="margin-bottom:12px;">
                            <label class="dstudio-label">PILIH KARAKTER SUARA (ELEVENLABS PRO / KLONING / GRATIS)</label>
                            <select id="voiceOnlySelect" class="dstudio-select" style="width:100%;">
                                <optgroup id="voiceCloneOptgroup" label="🧬 Suara Kloning Saya" <?= empty($voiceClones) ? 'style="display:none;"' : '' ?>>
                                    <?php foreach (($voiceClones ?? []) as $vc): ?>
                                        <option value="clone:<?= (int) $vc['id'] ?>">🧬 [Kloning<?= ! empty($vc['elevenlabs_voice_id']) ? ' ElevenLabs' : '' ?>] <?= Helpers::e((string) $vc['name']) ?> (<?= ($vc['gender'] ?? 'female') === 'male' ? 'Laki-laki' : 'Perempuan' ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="✨ ElevenLabs Audio Pro (Ultra-Realistis)">
                                    <?php foreach (($elevenVoices ?? []) as $ev): ?>
                                        <option value="<?= Helpers::e($ev['id']) ?>">✨ <?= Helpers::e($ev['name'] . ' (' . $ev['gender'] . ' • ' . $ev['role'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="🎙️ Presenter Bawaan Indonesia (Gratis)">
                                    <?php foreach ($voices as $v): ?>
                                        <option value="<?= Helpers::e($v['id']) ?>"><?= Helpers::e($v['name'] . ' (' . $v['gender'] . ' • ' . $v['role'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                        <details class="dstudio-advanced" style="margin-bottom:12px;">
                            <summary>✨ Pengaturan Khusus ElevenLabs (Model, Stabilitas &amp; Ekspresi)</summary>
                            <div class="dstudio-adv-grid" style="margin-top:8px;">
                                <div>
                                    <label class="dstudio-label">MODEL ELEVENLABS</label>
                                    <select id="elevenModelSelect" class="dstudio-select" style="width:100%;">
                                        <option value="eleven_multilingual_v2" selected>Multilingual v2 (Terbaik Indonesia)</option>
                                        <option value="eleven_flash_v2_5">Flash v2.5 (Super Cepat)</option>
                                        <option value="eleven_turbo_v2_5">Turbo v2.5 (Cepat &amp; Tajam)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="dstudio-label">STABILITAS SUARA (<span id="elStabVal">0.55</span>)</label>
                                    <input type="range" id="elevenStability" min="0.1" max="1.0" step="0.05" value="0.55" style="width:100%;">
                                </div>
                                <div>
                                    <label class="dstudio-label">KEMIRIPAN TIMBRE (<span id="elSimVal">0.80</span>)</label>
                                    <input type="range" id="elevenSimilarity" min="0.1" max="1.0" step="0.05" value="0.80" style="width:100%;">
                                </div>
                                <div>
                                    <label class="dstudio-label">EKSPRESI GAYA (<span id="elStyleVal">0.20</span>)</label>
                                    <input type="range" id="elevenStyle" min="0.0" max="1.0" step="0.05" value="0.20" style="width:100%;">
                                </div>
                            </div>
                        </details>
                        <div style="margin-bottom:12px;">
                            <label class="dstudio-label">TEKS NARASI BERITA</label>
                            <textarea id="voiceOnlyText" rows="4" class="dstudio-input" placeholder="Tempelkan naskah berita atau narasi Anda di sini..."></textarea>
                        </div>
                        <div id="voiceAlert" class="hidden"></div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                            <button type="button" id="generateVoiceBtn" class="dstudio-render-btn">🎙️ Buat &amp; Putar Audio MP3</button>
                            <a id="downloadVoiceLink" href="#" download class="dstudio-download-btn hidden">⬇ Unduh MP3</a>
                        </div>
                        <audio id="voiceAudioPlayer" controls class="hidden" style="width:100%;margin-top:14px;"></audio>
                    </div>
                </div>

                <!-- =========================================================
                     PANEL 4: GALERI PROYEK SAYA
                     ========================================================= -->
                <div id="panel-gallery" class="studio-panel hidden">
                    <div class="dstudio-composer-card">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                            <h2 style="margin:0;font-size:17px;color:#f8fafc;">📁 Galeri &amp; Riwayat Render Saya</h2>
                            <?php if (! empty($generations)): ?>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                    <button type="button" id="clearFailedGalleryBtn" class="dstudio-mini-danger" style="padding:6px 12px;font-size:12px;">🧹 Hapus Yang Gagal</button>
                                    <button type="button" id="clearAllGalleryBtn" class="dstudio-mini-danger" style="padding:6px 12px;font-size:12px;">🗑 Hapus Semua</button>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (empty($generations)): ?>
                            <p style="color:#94a3b8;font-size:13px;">Belum ada riwayat render. Mulai buat video atau gambar pertama Anda!</p>
                        <?php else: ?>
                            <div class="dstudio-gallery-grid" id="galleryGrid">
                                <?php foreach ($generations as $g): ?>
                                    <?php $mediaUrl = $g['local_file_url'] ?: $g['result_url']; ?>
                                    <div class="dstudio-gallery-item" data-gen-id="<?= (int) $g['id'] ?>">
                                        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px;">
                                            <span style="font-size:10.5px;font-weight:700;color:#94a3b8;"><?= Helpers::e(strtoupper((string) $g['category']) . ' • ' . $g['model_label']) ?></span>
                                            <span class="<?= $g['status'] === 'completed' ? 'dstudio-tag-new' : 'dstudio-tag-hot' ?>"><?= Helpers::e(strtoupper((string) $g['status'])) ?></span>
                                        </div>
                                        <?php if ($mediaUrl && $g['category'] === 'video'): ?>
                                            <video src="<?= Helpers::e((string) $mediaUrl) ?>" controls style="width:100%;aspect-ratio:16/9;background:#000;border-radius:8px;"></video>
                                        <?php elseif ($mediaUrl && $g['category'] === 'image'): ?>
                                            <img src="<?= Helpers::e((string) $mediaUrl) ?>" alt="Hasil" style="width:100%;aspect-ratio:16/9;object-fit:cover;border-radius:8px;">
                                        <?php endif; ?>
                                        <p style="font-size:12px;color:#94a3b8;margin:8px 0;"><?= Helpers::e(mb_substr((string) $g['prompt'], 0, 110)) ?></p>
                                        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;font-size:11.5px;">
                                            <span style="color:#64748b;"><?= Helpers::formatRp((int) $g['cost_idr']) ?></span>
                                            <div style="display:flex;gap:6px;align-items:center;">
                                                <?php if ($mediaUrl): ?>
                                                    <a href="<?= Helpers::e((string) $mediaUrl) ?>" download class="dstudio-download-btn" style="padding:5px 10px;font-size:11.5px;">⬇ Unduh</a>
                                                <?php endif; ?>
                                                <button type="button" class="dstudio-mini-danger gallery-del-btn" data-id="<?= (int) $g['id'] ?>">🗑 Hapus</button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>
</div>

<script src="/assets/studio.js?v=<?= @filemtime(__DIR__ . '/../public/assets/studio.js') ?: '20261223' ?>"></script>
