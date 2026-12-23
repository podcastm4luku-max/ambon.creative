(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const state = {
    toolId: document.querySelector('.tool-chip.active')?.dataset.tool || 'ai_avatar',
    videoEngine: document.getElementById('videoEngineSelect')?.value
      || document.querySelector('.engine-card.active')?.dataset.engine
      || 'selfhosted-lipsync',
    videoImageData: '',
    videoAudioUrl: '',
    imageMode: 'text2img',
    imageRefData: '',
    lastImageUrl: '',
  };

  function showAlert(id, msg, type = 'info') {
    const el = document.getElementById(id);
    if (!el) return;
    el.className = 'alert ' + (type === 'ok' ? 'alert-ok' : type === 'err' ? 'alert-err' : 'alert-info');
    el.textContent = msg;
  }

  function updateNavCredits(val) {
    const el = document.getElementById('navCreditValue');
    if (el && Number.isFinite(Number(val))) {
      el.textContent = 'Rp ' + Number(val).toLocaleString('id-ID');
    }
  }

  function readFileAsDataUrl(file) {
    return new Promise((resolve) => {
      const r = new FileReader();
      r.onload = (e) => resolve(e.target?.result || '');
      r.onerror = () => resolve('');
      r.readAsDataURL(file);
    });
  }

  // Studio panel switching (sidebar + mode pills + inline triggers)
  function switchStudioPanel(target) {
    if (!target) return;
    document.querySelectorAll('.studio-tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.panel === target);
    });
    document.querySelectorAll('.studio-panel').forEach((p) => p.classList.add('hidden'));
    document.getElementById('panel-' + target)?.classList.remove('hidden');
  }

  document.querySelectorAll('.studio-tab, .studio-tab-trigger').forEach((btn) => {
    btn.addEventListener('click', () => switchStudioPanel(btn.dataset.panel));
  });

  // Auto-open tab from URL query (?tab=image or ?tab=voice)
  const initTab = new URLSearchParams(window.location.search).get('tab');
  if (initTab) {
    switchStudioPanel(initTab);
  }

  // Hydrate draft sent from homepage dark studio composer
  try {
    const rawDraft = sessionStorage.getItem('amboina_home_draft');
    if (rawDraft) {
      sessionStorage.removeItem('amboina_home_draft');
      const draft = JSON.parse(rawDraft);
      if (draft && typeof draft === 'object') {
        if (draft.mode === 'image' && draft.prompt) {
          const ip = document.getElementById('imagePrompt');
          if (ip) ip.value = draft.prompt;
        } else if (draft.mode === 'voice' && draft.prompt) {
          const vp = document.getElementById('voiceOnlyText');
          if (vp) vp.value = draft.prompt;
        } else {
          if (draft.prompt) {
            const tp = document.getElementById('videoPrompt');
            if (tp) tp.value = draft.prompt;
          }
          if (draft.engine) {
            const engSel = document.getElementById('videoEngineSelect');
            if (engSel && engSel.querySelector('option[value="' + draft.engine + '"]')) {
              engSel.value = draft.engine;
              state.videoEngine = draft.engine;
            }
            const engCard = document.querySelector('.engine-card[data-engine="' + draft.engine + '"]');
            if (engCard) {
              document.querySelectorAll('.engine-card').forEach((b) => b.classList.remove('active'));
              engCard.classList.add('active');
              state.videoEngine = draft.engine;
            }
          }
          if (draft.duration && document.getElementById('videoDuration')) {
            document.getElementById('videoDuration').value = String(draft.duration);
          }
          if (draft.resolution && document.getElementById('videoResolution')) {
            document.getElementById('videoResolution').value = String(draft.resolution);
          }
          if (draft.ratio && document.getElementById('videoRatio')) {
            document.getElementById('videoRatio').value = String(draft.ratio);
          }
          if (draft.imageData) {
            state.videoImageData = draft.imageData;
            const img = document.getElementById('videoImagePreview');
            const wrap = document.getElementById('videoImagePreviewWrap');
            if (img) { img.src = draft.imageData; img.classList.remove('hidden'); }
            document.getElementById('videoPlusIcon')?.classList.add('hidden');
            wrap?.classList.remove('hidden');
          }
        }
      }
    }
  } catch (_) {}

  // 10 tools selection
  document.querySelectorAll('.tool-chip').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.tool-chip').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      state.toolId = btn.dataset.tool || 'text_to_video';
      const lbl = btn.dataset.label || state.toolId;
      const desc = btn.dataset.desc || '';
      const topLbl = document.getElementById('activeToolTopLabel');
      const badge = document.getElementById('activeToolBadge');
      const descEl = document.getElementById('activeToolDesc');
      if (topLbl) topLbl.textContent = 'Alat Aktif: ' + lbl + (desc ? ' — ' + desc : '');
      if (badge) badge.textContent = '✦ ' + lbl.toUpperCase();
      if (descEl) descEl.textContent = desc;
      if (state.toolId === 'ai_voice') {
        switchStudioPanel('voice');
      }
    });
  });

  // Video engine selection (compact dropdown + legacy cards)
  document.getElementById('videoEngineSelect')?.addEventListener('change', (e) => {
    state.videoEngine = e.target.value || 'selfhosted-lipsync';
  });
  document.querySelectorAll('.engine-card').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.engine-card').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      state.videoEngine = btn.dataset.engine || 'selfhosted-lipsync';
    });
  });

  // Sidebar Riwayat Generatif quick preview
  document.querySelectorAll('.dstudio-history-item').forEach((btn) => {
    btn.addEventListener('click', () => {
      const url = btn.dataset.media || '';
      const cat = btn.dataset.cat || 'video';
      if (!url) return;
      if (cat === 'image') {
        switchStudioPanel('image');
        const img = document.getElementById('resultImagePreview');
        const ph = document.getElementById('resultImagePlaceholder');
        const acts = document.getElementById('imageResultActions');
        const dl = document.getElementById('downloadImageLink');
        if (img && ph && acts && dl) {
          img.src = url;
          img.classList.remove('hidden');
          ph.classList.add('hidden');
          dl.href = url;
          acts.classList.remove('hidden');
        }
      } else {
        switchStudioPanel('video');
        const player = document.getElementById('resultVideoPlayer');
        const ph = document.getElementById('resultVideoPlaceholder');
        const acts = document.getElementById('videoResultActions');
        const dl = document.getElementById('downloadVideoLink');
        const statusBadge = document.getElementById('videoStatusBadge');
        if (player && ph && acts && dl) {
          player.src = url;
          player.classList.remove('hidden');
          ph.classList.add('hidden');
          dl.href = url;
          acts.classList.remove('hidden');
          if (statusBadge) statusBadge.textContent = '✓ Riwayat';
          document.getElementById('videoPreviewStage')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
    });
  });

  // Video image upload
  document.getElementById('videoImageFile')?.addEventListener('change', async (e) => {
    const f = e.target.files?.[0];
    if (!f) return;
    state.videoImageData = await readFileAsDataUrl(f);
    const img = document.getElementById('videoImagePreview');
    const wrap = document.getElementById('videoImagePreviewWrap');
    const plus = document.getElementById('videoPlusIcon');
    if (img) {
      img.src = state.videoImageData;
      img.classList.remove('hidden');
    }
    if (plus) plus.classList.add('hidden');
    if (wrap) wrap.classList.remove('hidden');
  });

  document.getElementById('clearVideoImgBtn')?.addEventListener('click', () => {
    state.videoImageData = '';
    const inp = document.getElementById('videoImageFile');
    if (inp) inp.value = '';
    const img = document.getElementById('videoImagePreview');
    if (img) { img.src = ''; img.classList.add('hidden'); }
    document.getElementById('videoPlusIcon')?.classList.remove('hidden');
    document.getElementById('videoImagePreviewWrap')?.classList.add('hidden');
  });

  // Video custom audio upload (AI Lip Sync)
  document.getElementById('videoAudioFile')?.addEventListener('change', async (e) => {
    const f = e.target.files?.[0];
    if (!f) return;
    showAlert('videoAlert', '⏳ Mengunggah audio Lip-Sync...', 'info');
    const fd = new FormData();
    fd.append('file', f);
    fd.append('kind', 'audio');
    const res = await fetch('/api/upload-media', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': csrf },
      body: fd,
    });
    const d = await res.json();
    if (res.ok && d.ok) {
      state.videoAudioUrl = d.url;
      showAlert('videoAlert', '✓ Audio Lip-Sync siap dipakai: ' + (d.name || f.name), 'ok');
    } else {
      showAlert('videoAlert', d.message || 'Gagal upload audio.', 'err');
    }
  });

  // Poll generation helper (up to ~14 min for long GTX 1650 SadTalker renders)
  async function pollGeneration(genId, onStatus) {
    for (let i = 0; i < 240; i++) {
      await new Promise((r) => setTimeout(r, 3500));
      try {
        const res = await fetch('/api/generations/' + genId + '/status', { headers: { Accept: 'application/json' } });
        const d = await res.json();
        if (d.status === 'completed' && d.result_url) return { ok: true, data: d };
        if (d.status === 'failed' || !d.ok) return { ok: false, message: d.message || 'Render gagal.' };
        if (onStatus) onStatus(d.provider_status || 'PROCESSING');
      } catch (_) {}
    }
    return { ok: false, message: 'Waktu tunggu habis.' };
  }

  // Submit Video AI
  document.getElementById('submitVideoBtn')?.addEventListener('click', async () => {
    const btn = document.getElementById('submitVideoBtn');
    const prompt = (document.getElementById('videoPrompt')?.value || '').trim();
    if (!prompt) {
      showAlert('videoAlert', 'Tulis naskah atau prompt terlebih dahulu.', 'err');
      return;
    }

    btn.disabled = true;
    const badge = document.getElementById('videoStatusBadge');
    if (badge) badge.textContent = '⏳ Mengirim...';
    showAlert('videoAlert', '⏳ Mengirim permintaan render ke mesin ' + state.videoEngine + '...', 'info');

    try {
      const res = await fetch('/api/ai/video', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({
          engine_id: state.videoEngine,
          tool_id: state.toolId,
          prompt: prompt,
          image_source: state.videoImageData,
          audio_source_url: state.videoAudioUrl,
          voice_id: document.getElementById('videoVoiceId')?.value || 'nadya_news',
          duration: Number(document.getElementById('videoDuration')?.value || 10),
          aspect_ratio: document.getElementById('videoRatio')?.value || '16:9',
          resolution: document.getElementById('videoResolution')?.value || '720p',
          camera_movement: document.getElementById('videoCamera')?.value || '',
          video_style: document.getElementById('videoStyle')?.value || '',
          motion_preset: document.getElementById('motionPreset')?.value || '',
          background_preset: document.getElementById('bgPreset')?.value || '',
        }),
      });
      const d = await res.json();
      if (!res.ok || !d.ok) {
        showAlert('videoAlert', d.message || 'Gagal memulai render.', 'err');
        if (badge) badge.textContent = 'Gagal';
        btn.disabled = false;
        return;
      }

      if (d.remaining_credits_idr !== undefined) updateNavCredits(d.remaining_credits_idr);

      let result;
      if (d.status === 'completed' && d.result_url) {
        result = { ok: true, data: d };
      } else {
        showAlert('videoAlert', '⏳ Render berjalan di ' + d.model_label + ' (Biaya: Rp ' + Number(d.cost_idr).toLocaleString('id-ID') + ')...', 'info');
        result = await pollGeneration(d.generation_id, (st) => {
          if (badge) badge.textContent = '⏳ Merender...';
          showAlert('videoAlert', '⏳ ' + st, 'info');
        });
      }

      if (!result.ok) {
        showAlert('videoAlert', result.message, 'err');
        if (badge) badge.textContent = 'Gagal';
      } else {
        const player = document.getElementById('resultVideoPlayer');
        const ph = document.getElementById('resultVideoPlaceholder');
        const acts = document.getElementById('videoResultActions');
        const dl = document.getElementById('downloadVideoLink');
        if (player && ph && acts && dl) {
          player.src = result.data.result_url;
          player.classList.remove('hidden');
          ph.classList.add('hidden');
          dl.href = result.data.result_url;
          acts.classList.remove('hidden');
          player.play().catch(() => {});
        }
        if (badge) badge.textContent = '✓ Selesai HD';
        showAlert('videoAlert', '✓ Video AI HD selesai dirender dan tersimpan di Galeri Saya!', 'ok');
      }
    } catch (e) {
      showAlert('videoAlert', 'Kesalahan jaringan saat menghubungi server.', 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Image Studio mode toggle
  document.querySelectorAll('.img-mode-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.imageMode = btn.dataset.mode || 'text2img';
      document.querySelectorAll('.img-mode-btn').forEach((b) => {
        b.className = 'btn btn-sm img-mode-btn ' + (b === btn ? 'btn-primary' : 'btn-secondary');
      });
      document.getElementById('img2imgRefBox')?.classList.toggle('hidden', state.imageMode !== 'img2img');
    });
  });

  document.getElementById('imageRefFile')?.addEventListener('change', async (e) => {
    const f = e.target.files?.[0];
    state.imageRefData = f ? await readFileAsDataUrl(f) : '';
  });

  // Submit Image AI (Raphael-style)
  document.getElementById('submitImageBtn')?.addEventListener('click', async () => {
    const btn = document.getElementById('submitImageBtn');
    const prompt = (document.getElementById('imagePrompt')?.value || '').trim();
    if (!prompt) {
      showAlert('imageAlert', 'Tulis deskripsi gambar terlebih dahulu.', 'err');
      return;
    }
    btn.disabled = true;
    showAlert('imageAlert', '⏳ Membuat gambar HD 2K/4K...', 'info');

    try {
      const res = await fetch('/api/ai/image', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({
          engine_id: document.getElementById('imageEngineId')?.value || 'gpt-image-2',
          mode: state.imageMode,
          prompt: prompt,
          style: document.getElementById('imageStyle')?.value || '',
          lighting: document.getElementById('imageLighting')?.value || '',
          composition: document.getElementById('imageComposition')?.value || '',
          aspect_ratio: document.getElementById('imageRatio')?.value || '16:9',
          resolution: document.getElementById('imageResolution')?.value || '2k',
          negative_prompt: document.getElementById('imageNegative')?.value || '',
          reference_images: state.imageRefData ? [state.imageRefData] : [],
        }),
      });
      const d = await res.json();
      if (!res.ok || !d.ok) {
        showAlert('imageAlert', d.message || 'Gagal membuat gambar.', 'err');
        btn.disabled = false;
        return;
      }

      if (d.remaining_credits_idr !== undefined) updateNavCredits(d.remaining_credits_idr);
      let finalUrl = d.result_url;
      if (d.status !== 'completed') {
        const poll = await pollGeneration(d.generation_id);
        if (!poll.ok) {
          showAlert('imageAlert', poll.message, 'err');
          btn.disabled = false;
          return;
        }
        finalUrl = poll.data.result_url;
      }

      state.lastImageUrl = finalUrl;
      const img = document.getElementById('resultImagePreview');
      const ph = document.getElementById('resultImagePlaceholder');
      const acts = document.getElementById('imageResultActions');
      const dl = document.getElementById('downloadImageLink');
      if (img && ph && acts && dl) {
        img.src = finalUrl;
        img.classList.remove('hidden');
        ph.classList.add('hidden');
        dl.href = finalUrl;
        acts.classList.remove('hidden');
      }
      showAlert('imageAlert', '✓ Gambar HD selesai! Bisa langsung unduh atau klik "🎬 Jadikan Foto Video AI".', 'ok');
    } catch (e) {
      showAlert('imageAlert', 'Gagal terhubung ke server.', 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // Send generated image directly to Video Studio
  document.getElementById('sendImgToVideoBtn')?.addEventListener('click', () => {
    if (!state.lastImageUrl) return;
    state.videoImageData = state.lastImageUrl;
    const img = document.getElementById('videoImagePreview');
    const wrap = document.getElementById('videoImagePreviewWrap');
    if (img) { img.src = state.lastImageUrl; img.classList.remove('hidden'); }
    document.getElementById('videoPlusIcon')?.classList.add('hidden');
    if (wrap) wrap.classList.remove('hidden');
    switchStudioPanel('video');
    showAlert('videoAlert', '✓ Gambar HD dari Studio Gambar sudah dipasang sebagai Foto Sumber Video AI!', 'ok');
  });

  // Live ElevenLabs slider value labels
  document.getElementById('elevenStability')?.addEventListener('input', (e) => {
    const el = document.getElementById('elStabVal');
    if (el) el.textContent = Number(e.target.value).toFixed(2);
  });
  document.getElementById('elevenSimilarity')?.addEventListener('input', (e) => {
    const el = document.getElementById('elSimVal');
    if (el) el.textContent = Number(e.target.value).toFixed(2);
  });
  document.getElementById('elevenStyle')?.addEventListener('input', (e) => {
    const el = document.getElementById('elStyleVal');
    if (el) el.textContent = Number(e.target.value).toFixed(2);
  });

  // AI Voice (ElevenLabs Pro + Voice Cloning + Free Indonesian Studio)
  document.getElementById('generateVoiceBtn')?.addEventListener('click', async () => {
    const btn = document.getElementById('generateVoiceBtn');
    const text = (document.getElementById('voiceOnlyText')?.value || '').trim();
    const voiceId = document.getElementById('voiceOnlySelect')?.value || 'nadya_news';
    if (!text) {
      showAlert('voiceAlert', 'Tulis teks narasi terlebih dahulu.', 'err');
      return;
    }
    btn.disabled = true;
    const isEleven = voiceId.startsWith('eleven:');
    showAlert('voiceAlert', isEleven ? '⏳ Membuat audio ultra-realistis via ElevenLabs...' : '⏳ Membuat audio narasi Bahasa Indonesia...', 'info');
    try {
      const res = await fetch('/api/ai/voice', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({
          text: text,
          voice_id: voiceId,
          eleven_model_id: document.getElementById('elevenModelSelect')?.value || 'eleven_multilingual_v2',
          eleven_stability: Number(document.getElementById('elevenStability')?.value || 0.55),
          eleven_similarity: Number(document.getElementById('elevenSimilarity')?.value || 0.80),
          eleven_style: Number(document.getElementById('elevenStyle')?.value || 0.20),
        }),
      });
      const d = await res.json();
      if (!res.ok || !d.ok) {
        showAlert('voiceAlert', d.message || 'Gagal membuat suara.', 'err');
      } else {
        const audio = document.getElementById('voiceAudioPlayer');
        const dl = document.getElementById('downloadVoiceLink');
        if (audio && dl) {
          audio.src = d.audio_url;
          audio.classList.remove('hidden');
          dl.href = d.audio_url;
          dl.classList.remove('hidden');
          audio.play().catch(() => {});
        }
        showAlert('voiceAlert', d.provider === 'elevenlabs'
          ? '✓ Audio ElevenLabs Pro selesai! Siap diputar & diunduh (MP3).'
          : '✓ Audio narasi MP3 siap diputar dan diunduh!', 'ok');
      }
    } catch (e) {
      showAlert('voiceAlert', 'Kesalahan koneksi.', 'err');
    } finally {
      btn.disabled = false;
    }
  });

  // =========================================================================
  // DELETE RIWAYAT GENERATIF (SINGLE & CLEAR ALL / FAILED)
  // =========================================================================
  async function deleteGenerationById(genId) {
    if (!genId || !confirm('Hapus item riwayat render ini?')) return;
    try {
      const res = await fetch('/api/generations/' + genId + '/delete', {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      });
      const d = await res.json();
      if (res.ok && d.ok) {
        document.querySelectorAll('[data-gen-id="' + genId + '"]').forEach((el) => el.remove());
        const remaining = document.querySelectorAll('#galleryGrid .dstudio-gallery-item').length;
        document.querySelectorAll('.dstudio-count-pill').forEach((p) => { p.textContent = String(remaining); });
      }
    } catch (_) {}
  }

  document.addEventListener('click', (e) => {
    const delBtn = e.target.closest('.dstudio-history-del, .gallery-del-btn');
    if (delBtn) {
      e.preventDefault();
      e.stopPropagation();
      deleteGenerationById(delBtn.dataset.id);
    }
  });

  async function clearGenerations(onlyFailed) {
    const msg = onlyFailed
      ? 'Hapus semua riwayat render yang GAGAL / macet?'
      : 'Hapus SEMUA riwayat render di Riwayat Generatif dan Galeri Saya?';
    if (!confirm(msg)) return;
    try {
      const res = await fetch('/api/generations/clear', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ only_failed: !!onlyFailed }),
      });
      const d = await res.json();
      if (res.ok && d.ok) {
        window.location.reload();
      }
    } catch (_) {}
  }

  document.getElementById('clearHistoryBtn')?.addEventListener('click', () => clearGenerations(false));
  document.getElementById('clearAllGalleryBtn')?.addEventListener('click', () => clearGenerations(false));
  document.getElementById('clearFailedGalleryBtn')?.addEventListener('click', () => clearGenerations(true));

  // =========================================================================
  // VOICE CLONING (SAVE SAMPLE, USE IN VIDEO AI, DELETE)
  // =========================================================================
  function appendCloneOption(selectOptgroupId, clone) {
    const grp = document.getElementById(selectOptgroupId);
    if (!grp) return;
    grp.style.display = '';
    const opt = document.createElement('option');
    opt.value = 'clone:' + clone.id;
    opt.textContent = '🧬 [Kloning] ' + clone.name + ' (' + (clone.gender === 'male' ? 'Laki-laki' : 'Perempuan') + ')';
    grp.prepend(opt);
  }

  document.getElementById('saveCloneVoiceBtn')?.addEventListener('click', async () => {
    const btn = document.getElementById('saveCloneVoiceBtn');
    const name = (document.getElementById('cloneVoiceName')?.value || '').trim();
    const gender = document.getElementById('cloneVoiceGender')?.value || 'female';
    const file = document.getElementById('cloneVoiceFile')?.files?.[0];
    if (!name) {
      showAlert('cloneVoiceAlert', 'Isi nama profil suara kloning terlebih dahulu.', 'err');
      return;
    }
    if (!file) {
      showAlert('cloneVoiceAlert', 'Unggah file sampel suara asli Anda (5–30 detik MP3/WAV/M4A).', 'err');
      return;
    }
    btn.disabled = true;
    showAlert('cloneVoiceAlert', '⏳ Menyimpan sampel suara & membuat profil Voice Cloning...', 'info');
    try {
      const fd = new FormData();
      fd.append('name', name);
      fd.append('gender', gender);
      fd.append('audio', file);
      const res = await fetch('/api/voice-clones', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        body: fd,
      });
      const d = await res.json();
      if (!res.ok || !d.ok) {
        showAlert('cloneVoiceAlert', d.message || 'Gagal menyimpan kloning suara.', 'err');
      } else {
        const c = d.clone;
        appendCloneOption('videoCloneOptgroup', c);
        appendCloneOption('voiceCloneOptgroup', c);
        const vSel = document.getElementById('videoVoiceId');
        const oSel = document.getElementById('voiceOnlySelect');
        if (vSel) vSel.value = 'clone:' + c.id;
        if (oSel) oSel.value = 'clone:' + c.id;

        const list = document.getElementById('voiceClonesList');
        if (list) {
          const item = document.createElement('div');
          item.className = 'dstudio-clone-item';
          item.dataset.cloneId = String(c.id);
          item.innerHTML =
            '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">' +
            '<div><strong style="color:#f8fafc;font-size:13px;">🧬 ' + c.name.replace(/</g, '&lt;') + '</strong>' +
            '<span style="font-size:11px;color:#94a3b8;margin-left:6px;">(' + (c.gender === 'male' ? 'Laki-laki' : 'Perempuan') + ')</span></div>' +
            '<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">' +
            '<audio src="' + c.sample_url + '" controls style="height:28px;max-width:190px;"></audio>' +
            '<button type="button" class="dstudio-download-btn use-clone-video-btn" data-clone-id="' + c.id + '" style="padding:5px 10px;font-size:11.5px;">🎬 Pakai di Video AI</button>' +
            '<button type="button" class="dstudio-mini-danger del-clone-btn" data-clone-id="' + c.id + '">🗑 Hapus</button>' +
            '</div></div>';
          list.prepend(item);
        }
        document.getElementById('cloneVoiceName').value = '';
        document.getElementById('cloneVoiceFile').value = '';
        showAlert('cloneVoiceAlert', '✓ Suara kloning "' + c.name + '" aktif! Sudah otomatis dipilih untuk Video AI & Audio Studio.', 'ok');
      }
    } catch (_) {
      showAlert('cloneVoiceAlert', 'Gagal terhubung ke server.', 'err');
    } finally {
      btn.disabled = false;
    }
  });

  document.addEventListener('click', async (e) => {
    const useBtn = e.target.closest('.use-clone-video-btn');
    if (useBtn) {
      const cid = useBtn.dataset.cloneId;
      const vSel = document.getElementById('videoVoiceId');
      if (vSel) vSel.value = 'clone:' + cid;
      switchStudioPanel('video');
      showAlert('videoAlert', '✓ Suara Kloning sudah dipilih! Tulis naskah & klik Render Video AI HD.', 'ok');
      return;
    }
    const delClone = e.target.closest('.del-clone-btn');
    if (delClone) {
      const cid = delClone.dataset.cloneId;
      if (!cid || !confirm('Hapus profil suara kloning ini?')) return;
      try {
        const res = await fetch('/api/voice-clones/' + cid + '/delete', {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        });
        const d = await res.json();
        if (res.ok && d.ok) {
          document.querySelectorAll('.dstudio-clone-item[data-clone-id="' + cid + '"]').forEach((el) => el.remove());
          document.querySelectorAll('option[value="clone:' + cid + '"]').forEach((o) => o.remove());
        }
      } catch (_) {}
    }
  });
})();
