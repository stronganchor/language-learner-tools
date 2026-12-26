const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '../../..');
const php = fs.readFileSync(path.join(root, 'includes/pages/voice-review.php'), 'utf8');
const strings = Object.fromEntries([...php.matchAll(/'(\w+)' => __\('([^']+)',/g)].map(m => [m[1], m[2]]));

test.use({ hasTouch: true });

async function launch(page, options = {}) {
  await page.setViewportSize({ width: 360, height: 640 });
  await page.route('https://review.test/**', route => route.fulfill({ body: '<!doctype html>' }));
  await page.goto('https://review.test/');
  await page.setContent(`
    <style>button { width:100%; height:78px; background:purple; text-transform:uppercase; }
      textarea { padding:50px; max-width:10px; } body { height:180vh; }</style>
    <button data-ll-voice-review="17"><span>Review</span></button>
  `);
  await page.addStyleTag({ path: path.join(root, 'css/voice-review.css') });
  await page.evaluate(({ strings, options }) => {
    window.llVoiceReview = {
      nonce: 'nonce', locale: 'tr_TR', ajaxUrl: '/wp-admin/admin-ajax.php',
      wordsets: [{ id: 3, name: 'Other' }, { id: 17, name: 'Bingöl Merkez' }], strings: { ...strings, ...options.strings }
    };
    const queue = options.queue || [[52, '20200101'], [51, '20210101']];
    const words = queue.map(([id, date], i) => ({
      id, title: 'word ' + (i + 1), translation: 'çeviri', note: '', approved: false,
      can_edit_text: options.canEditText, target_lang: 'zza', translation_lang: 'tr',
      image_url: 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><text x="25" y="60" style="font-size:42px">🍎</text></svg>'),
      revision: String(id),
      recordings: ['Isolation', 'Introduction', 'Question', 'Sentence'].slice(0, options.takes || 3).map((type, n) => ({
        id: id * 10 + n, date, type, text: 'text ' + n, translation: n === options.untranslated ? '' : 'çeviri ' + n,
        ipa: 'secret-ipa', audio_url: '/sample' + id + n
      }))
    }));
    const cursor = word => word.recordings.map(take => take.date).sort()[0] + '000000' + String(word.id).padStart(20, '0');
    window.calls = [];
    window.played = [];
    window.closedTracks = 0;
    if (!options.real) window.Audio = class {
      play() {
        window.audio = this;
        if (this.src.startsWith('data:')) return Promise.resolve();
        window.played.push(this.src);
        if (options.blocked && window.played.length === 1) return Promise.reject(new DOMException('', 'NotAllowedError'));
        return Promise.resolve();
      }
      pause() { window.paused = true; }
      removeAttribute() {}
      load() {}
    };
    Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: {
      getUserMedia: async () => {
        if (options.real) {
          const ctx = new AudioContext();
          const oscillator = ctx.createOscillator();
          const destination = ctx.createMediaStreamDestination();
          oscillator.connect(destination);
          oscillator.start();
          await ctx.resume();
          return destination.stream;
        }
        return { getTracks: () => [{ stop: () => window.closedTracks++ }] };
      }
    } });
    if (!options.real) window.MediaRecorder = class {
      constructor() { this.mimeType = 'audio/mp4'; }
      start() { this.state = 'recording'; }
      stop() {
        this.state = 'inactive';
        setTimeout(() => { this.ondataavailable({ data: new Blob(['audio']) }); this.onstop(); }, 0);
      }
    };
    window.fetch = async (url, { body }) => {
      const params = Object.fromEntries(body);
      const { action, op, mode, revision, recording_id, word_id, after, changes, audio, wordset_id, nonce } = params;
      window.calls.push({ ...params, audio: audio?.name, type: audio?.type, size: audio?.size });
      if (options.interrupt === op) {
        options.interrupt = '';
        throw new Error('Offline');
      }
      const reply = (success, data, status = 200) => ({ json: async () => ({ success, data }), ok: success, status });
      if (action !== 'll_voice_review' || nonce !== 'nonce') return reply(false, {}, 403);
      let word = word_id ? words.find(item => item.id === +word_id) :
        words.filter(item => cursor(item) > after && (mode === 'all' || !item.approved))
          .sort((a, b) => cursor(a).localeCompare(cursor(b)))[0];
      if (wordset_id === '3') word = null;
      if (op !== 'get') {
        if (revision !== word.revision || options.stale) return reply(false, { message: 'Stale' }, 409);
        if (op === 'save') {
          if (options.denyText) {
            word.can_edit_text = false;
            return reply(false, { message: 'Editing disabled' }, 403);
          }
          if (options.toggleEditing) word.can_edit_text = !word.can_edit_text;
          if (options.delay) {
            options.delay = false;
            await new Promise(resolve => { window.finish = resolve; });
          }
          const { recordings = [], ...values } = JSON.parse(changes);
          Object.assign(word, values);
          recordings.forEach(row => Object.assign(word.recordings.find(item => item.id === row.id), row));
          word.approved = false;
        }
        if (op === 'approve') word.approved = true;
        if (op === 'archive') word.recordings = word.recordings.filter(item => item.id !== +recording_id);
        if (op === 'replace') Object.assign(word.recordings.find(item => item.id === +recording_id),
          { audio_url: '/new', date: '20261223' });
        word.revision += 'x';
        if (!word.recordings.length) {
          words.splice(words.indexOf(word), 1);
          word = null;
        }
      }
      const info = { word: word || null, remaining: words.filter(w => !w.approved).length, total: words.length };
      if (op === 'get' && word) {
        info.cursor = cursor(word);
        info.has_more = true;
        if (word.id === options.invisible) info.word = null;
      }
      return reply(true, JSON.parse(JSON.stringify(info)));
    };
  }, { strings, options });
  await page.addScriptTag({ path: path.join(root, 'js/voice-review.js') });
  await page.locator('button span').tap();
  if (options.canEditText === false) await expect(page.locator('.vr-title')).toHaveText('word 1');
  else await expect(page.locator('.vr-title')).toHaveValue('word 1');
}

test('read-only review presents plain text and supports audio, notes, retakes, archiving and approval', async ({ page }) => {
  await launch(page, { canEditText: false, untranslated: 1, takes: 4 });
  await expect(page.locator('.vr-hero > svg, .vr-hero textarea, .vr-clip textarea')).toHaveCount(0);
  await expect(page.locator('.vr-title')).toHaveAttribute('lang', 'zza');
  await expect(page.locator('.vr-titles .vr-translation')).toHaveText('çeviri');
  await expect(page.locator('.vr-clip .vr-text').first()).toHaveText('text 0');
  await expect(page.locator('.vr-clip .vr-translation').first()).toHaveText('çeviri 0');
  await expect(page.locator('.vr-clip .vr-translation').first()).toHaveAttribute('lang', 'tr');
  await expect(page.locator('.vr-clip .vr-translation').nth(1)).toBeHidden();
  await page.setViewportSize({ width: 320, height: 568 });
  await expect.poll(() => page.locator('.vr-content').evaluate(el =>
    [el.scrollHeight - el.clientHeight, el.scrollWidth - el.clientWidth])).toEqual([0, 0]);
  await page.locator('.vr-title').tap();
  await expect(page.locator('.vr-title')).not.toBeFocused();
  await page.locator('.vr-clip .vr-play').nth(1).tap();
  expect(await page.evaluate(() => window.played)).toEqual(['/sample520', '/sample521']);
  await page.locator('.vr-note').fill('Please check');
  await expect(page.locator('.vr-status')).toHaveText(strings.saved);
  await page.locator('.vr-again').nth(1).tap();
  await expect(page.locator('.vr-subject')).toHaveText('Introduction · text 1');
  await page.locator('.vr-stop').tap();
  await page.locator('.vr-replace').tap();
  await page.locator('.vr-clip .vr-archive').last().tap();
  await expect(page.locator('.vr-subject')).toHaveText('Sentence · text 3');
  await page.locator('.vr-options .vr-archive').tap();
  await expect(page.locator('.vr-clip')).toHaveCount(3);
  await expect(page.locator('dialog textarea')).toHaveCount(1);
  await expect(page.locator('.vr-note')).toHaveValue('Please check');
  await page.locator('.vr-approve').tap();
  await expect(page.locator('.vr-title')).toHaveText('word 2');
  const calls = await page.evaluate(() => window.calls);
  expect(calls.map(c => c.op)).toEqual(['get', 'save', 'replace', 'archive', 'approve', 'get']);
  expect(JSON.parse(calls[1].changes)).toEqual({ note: 'Please check' });
});

test('a changed editing setting takes effect on a note save without interrupting notes or audio', async ({ page }) => {
  await launch(page, { canEditText: true, toggleEditing: true });
  const note = page.locator('.vr-note');
  await note.fill('Check');
  await expect(page.locator('.vr-title')).toHaveText('word 1');
  await expect(page.locator('.vr-hero > svg, .vr-clip textarea')).toHaveCount(0);
  await expect(note).toBeFocused();
  await note.fill('Check this');
  await expect(page.locator('textarea.vr-title')).toHaveValue('word 1');
  await expect(page.locator('.vr-hero > svg')).toBeVisible();
  await expect(note).toBeFocused();
  await expect(note).toHaveValue('Check this');
  expect(await page.evaluate(() => window.played)).toEqual(['/sample520']);
});

test('a previously open editor can reload after text editing is revoked', async ({ page }) => {
  await launch(page, { canEditText: true, denyText: true });
  await page.locator('.vr-title').fill('Correction');
  await page.locator('.vr-approve').tap();
  await expect(page.locator('.vr-failure')).toContainText('Editing disabled');
  await expect(page.locator('.vr-title')).toHaveValue('Correction');
  page.once('dialog', popup => popup.accept());
  await page.locator('.vr-reload').tap();
  await expect(page.locator('.vr-title')).toHaveText('word 1');
  await expect(page.locator('dialog textarea')).toHaveCount(1);
  expect(await page.evaluate(() => window.calls.map(c => c.op))).toEqual(['get', 'save', 'get']);
});

test('sequential playback, single-screen controls, replay and close', async ({ page }) => {
  await launch(page);
  await expect(page.locator('dialog')).toBeVisible();
  await expect(page.locator('dialog')).not.toContainText('secret-ipa');
  await expect(page.locator('.vr-text').last()).toHaveValue('text 2');
  await expect(page.locator('.vr-clip .vr-translation').last()).toHaveValue('çeviri 2');
  for (const [width, height] of [[320, 568], [360, 640], [390, 844], [1024, 820]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(() => page.locator('.vr-content').evaluate(el => ({
      x: el.scrollWidth - el.clientWidth, y: el.scrollHeight - el.clientHeight
    }))).toEqual({ x: 0, y: 0 });
    expect((await page.locator('.vr-approve').boundingBox()).height).toBeGreaterThanOrEqual(44);
  }
  await page.evaluate(() => { window.audio.onended(); window.audio.onended(); window.audio.onended(); });
  expect(await page.evaluate(() => window.played)).toEqual(['/sample520', '/sample521', '/sample522']);
  await page.getByRole('button', { name: 'Play all' }).tap();
  await expect(page.locator('.vr-clip').first()).toHaveClass(/is-playing/);
  await page.keyboard.press('Escape');
  await expect(page.locator('[data-ll-voice-review]')).toBeFocused();
  expect(await page.evaluate(() => window.audio.onended)).toBeNull();
});

test('approval flushes edits including those entered during a save, previous revisits approved words', async ({ page }) => {
  await launch(page, { delay: true });
  await page.locator('.vr-title').fill('New title');
  await page.locator('.vr-hero .vr-translation').fill('New meaning');
  await page.locator('.vr-text').first().fill('Changed');
  await page.locator('.vr-clip .vr-translation').first().fill('Yeni');
  await page.waitForFunction(() => !!window.finish);
  await page.locator('.vr-note').fill('Follow up');
  await page.locator('.vr-approve').tap();
  await page.evaluate(() => window.finish());
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  const calls = await page.evaluate(() => window.calls);
  expect(calls.map(c => c.op)).toEqual(['get', 'save', 'save', 'approve', 'get']);
  expect(JSON.parse(calls[1].changes)).toEqual({ title: 'New title', translation: 'New meaning',
    recordings: [{ id: 520, text: 'Changed', translation: 'Yeni' }] });
  expect(JSON.parse(calls[2].changes)).toEqual({ note: 'Follow up' });
  await page.locator('.vr-previous').tap();
  await expect(page.locator('.vr-title')).toHaveValue('New title');
  await expect(page.locator('.vr-approve')).toHaveText('Approved');
  await page.locator('.vr-next').tap();
  await page.locator('.vr-approve').tap();
  await expect(page.locator('.vr-empty')).toContainText('All words reviewed');
  await page.locator('.vr-browse').tap();
  await expect(page.locator('.vr-title')).toHaveValue('New title');
});

test('oldest recording first with tied dates, invisible rows and approved history', async ({ page }) => {
  await launch(page, { queue: [[52, '20200101'], [53, '20210101'], [51, '20210101'], [27, '20200601']], invisible: 27 });
  const title = page.locator('.vr-title');
  await page.locator('.vr-approve').tap();
  await expect(title).toHaveValue('word 3');
  await page.locator('.vr-previous').tap();
  await expect(title).toHaveValue('word 1');
  await page.locator('.vr-next').tap();
  await expect(title).toHaveValue('word 3');
  await page.locator('.vr-next').tap();
  await expect(title).toHaveValue('word 2');
  const gets = await page.evaluate(() => window.calls.filter(c => c.op === 'get'));
  expect(gets.map(c => c.word_id || c.after)).toEqual([
    '', '2020010100000000000000000000000052', '2020060100000000000000000000000027', '52', '51', '2021010100000000000000000000000051'
  ]);
});

test('a retake keeps the original queue position without showing the same word again', async ({ page }) => {
  await launch(page, { takes: 1 });
  await page.locator('.vr-again').tap();
  await page.locator('.vr-stop').tap();
  await page.locator('.vr-replace').tap();
  await page.locator('.vr-next').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  await page.locator('.vr-previous').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 1');
  await page.locator('.vr-next').tap();
  await page.locator('.vr-next').tap();
  await expect(page.locator('.vr-empty')).toBeVisible();
  await page.locator('.vr-previous').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  await page.locator('.vr-replay').tap();
  expect(await page.evaluate(() => window.played.at(-1))).toBe('/sample510');
});

test('red trash control archives only the selected take after confirmation', async ({ page }) => {
  await launch(page);
  const trash = page.locator('.vr-clip .vr-archive').nth(1);
  await expect(trash).toHaveAccessibleName(strings.archive);
  await expect(trash.locator('svg')).toHaveCSS('stroke', 'rgb(192, 34, 50)');
  const target = await trash.boundingBox();
  expect(Math.min(target.width, target.height)).toBeGreaterThanOrEqual(44);
  await trash.tap();
  const confirm = page.locator('.vr-options .vr-archive');
  await expect(page.locator('.vr-hint')).toHaveText(strings.confirmArchive);
  await expect(confirm).toHaveAccessibleName(strings.archive);
  await expect(confirm).toHaveCSS('background-color', 'rgb(192, 34, 50)');
  await expect(confirm.locator('svg path')).toHaveAttribute('d', await trash.locator('svg path').getAttribute('d'));
  expect(await page.evaluate(() => window.calls.map(c => c.op))).toEqual(['get']);
  await confirm.tap();
  await expect(page.locator('.vr-clip')).toHaveCount(2);
  expect(await page.evaluate(() => window.calls.slice(1))).toEqual([
    expect.objectContaining({ op: 'archive', recording_id: '521' })
  ]);
});

test('removal requires confirmation and a new take requires acceptance before upload', async ({ page }) => {
  await launch(page);
  await page.locator('.vr-clip .vr-archive').first().tap();
  await page.locator('.vr-cancel').tap();
  await page.locator('.vr-again').first().tap();
  await page.locator('.vr-stop').tap();
  await expect(page.locator('.vr-preview')).toBeVisible();
  await page.locator('.vr-cancel').tap();
  expect(await page.evaluate(() => window.calls.length)).toBe(1);
  await page.locator('.vr-again').first().tap();
  await page.locator('.vr-stop').tap();
  await page.locator('.vr-replace').tap();
  await expect(page.locator('.vr-panel')).toBeHidden();
  expect(await page.evaluate(() => window.calls[1])).toMatchObject({ op: 'replace', recording_id: '520', audio: 'recording.mp4' });
  expect(await page.evaluate(() => window.closedTracks)).toBeGreaterThanOrEqual(2);
  for (let i = 0; i < 3; i++) {
    await page.locator('.vr-clip .vr-archive').first().tap();
    await page.locator('.vr-options .vr-archive').tap();
  }
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  await expect(page.locator('.vr-previous')).toBeDisabled();
  expect(await page.evaluate(() => window.calls.at(-1))).toMatchObject({ op: 'get', after: '2020010100000000000000000000000052' });
});

test('blocked audio can restart, stale edits cannot approve or overwrite changes', async ({ page }) => {
  await launch(page, { blocked: true, stale: true });
  await expect(page.locator('.vr-message')).toContainText('Tap Play');
  await page.locator('.vr-replay').tap();
  await expect(page.locator('.vr-clip').first()).toHaveClass(/is-playing/);
  await page.locator('.vr-title').fill('My correction');
  await page.locator('.vr-approve').tap();
  await expect(page.locator('.vr-failure')).toContainText('Stale');
  await expect(page.locator('.vr-title')).toHaveValue('My correction');
  expect(await page.evaluate(() => window.calls.map(item => item.op))).toEqual(['get', 'save']);
  page.once('dialog', popup => popup.accept());
  await page.locator('.vr-reload').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 1');
});

test('a failed save keeps the edits until retry, switching to all includes approved words', async ({ page }) => {
  await launch(page, { interrupt: 'save' });
  await page.locator('.vr-note').fill('My note');
  await page.locator('.vr-approve').tap();
  await expect(page.locator('.vr-note')).toHaveValue('My note');
  await page.locator('.vr-retry').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  await page.locator('.vr-mode').selectOption('all');
  await expect(page.locator('.vr-note')).toHaveValue('My note');
  await page.locator('.vr-approve').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  await page.locator('.vr-approve').tap();
  await page.locator('.vr-previous').tap();
  await expect(page.locator('.vr-title')).toHaveValue('word 2');
  await expect(page.locator('.vr-approve')).toHaveText('Approved');
});

test('Turkish controls fit on a small phone and interrupted capture can be retried', async ({ page }) => {
  await launch(page, { interrupt: 'replace', takes: 4, strings: {
    heading: 'Kayıtlarımı kontrol et', pending: 'Kontrol edilecekler', replay: 'Hepsini dinle',
    archive: 'Arşive taşı', replace: 'Kaydı gönder', note: 'Yöneticiye not bırakın', approve: 'Onayla'
  } });
  for (const [width, height] of [[320, 568], [360, 640]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(() => page.locator('.vr-content').evaluate(el => el.scrollHeight - el.clientHeight)).toBe(0);
  }
  await page.locator('.vr-again').first().tap();
  await expect(page.locator('.vr-stop')).toBeVisible();
  await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
  await page.locator('.vr-replace').tap();
  await expect(page.locator('.vr-preview')).toBeVisible();
  await page.locator('.vr-retry').tap();
  await expect(page.locator('.vr-panel')).toBeHidden();
  expect(await page.evaluate(() => window.calls.map(item => item.op))).toEqual(['get', 'replace', 'replace']);
});

test('native MediaRecorder previews a synthetic microphone or fails safely when unavailable', async ({ page }) => {
  await launch(page, { real: true });
  await page.locator('.vr-again').first().tap();
  if (!await page.evaluate(() => !!(window.MediaRecorder && window.AudioContext))) {
    await expect(page.locator('.vr-hint')).toContainText('Could not record');
    await page.locator('.vr-cancel').tap();
    await expect(page.locator('.vr-clip')).toHaveCount(3);
    expect(await page.evaluate(() => window.calls.length)).toBe(1);
    return;
  }
  await expect(page.locator('.vr-hint')).toContainText(/0:0[1-9]/);
  await page.locator('.vr-stop').tap();
  await expect(page.locator('.vr-preview')).toBeVisible();
  await expect(page.locator('.vr-preview')).toHaveAttribute('aria-label', 'Play new recording');
  await expect(page.locator('.vr-message')).toBeEmpty();
  await page.locator('.vr-replace').tap();
  await expect(page.locator('.vr-panel')).toBeHidden();
  const upload = await page.evaluate(() => window.calls[1]);
  expect(upload.type).toMatch(/^audio\/(webm|ogg|mpeg|wav|mp4)/);
  expect(upload.audio).toBe('recording.' + upload.type.split('/')[1].split(';')[0].replace('mpeg', 'mp3'));
  expect(upload.size).toBeGreaterThan(256);
});

test('the recorder and review share one equal-width row below the mobile alphabet controls', async ({ page }) => {
  await page.setContent(`<!doctype html><html lang="tr"><style>
    body { margin:0; font-family:system-ui,sans-serif }
    .ll-tools-compact-site-header a.zo-recorder-link {
      box-sizing:border-box; display:inline-flex; align-items:center; justify-content:center;
      gap:6px; min-height:44px; padding:6px 14px; font:600 15px/1.25 system-ui; white-space:nowrap;
    }
    @media(max-width:600px) {
      .ll-tools-compact-site-header a.zo-recorder-link { order:1; flex-basis:100% }
    }
  </style>
  <header class="ll-tools-header-language-switcher ll-tools-compact-site-header">
    <div class="ll-tools-compact-site-header__inner">
      <a class="ll-tools-compact-site-header__brand"><img class="ll-tools-compact-site-header__logo" alt="">
        <span class="ll-tools-compact-site-header__title">Zazaca Öğren <span class="ll-zza-subtitle" lang="zza" data-ll-zza>Zazaki Bımus</span></span></a>
      <div class="ll-tools-compact-site-header__controls">
        <nav><span class="ll-lang-switcher__summary">TR</span></nav>
        <span data-ll-zza-slot><span data-ll-zza-switch>ı · i</span></span>
        <button class="ll-voice-launch"><svg width="20" height="20"></svg><span>Kayıt kontrolü</span></button>
        <a class="zo-recorder-link"><svg width="19" height="19"></svg><span>Ses Kaydedici</span></a>
        <nav class="ll-account-menu--family"><span>Üye</span><span class="ll-family-points">123</span></nav>
      </div>
    </div>
  </header>`);
  for (const asset of ['zazaki-alphabet', 'language-switcher', 'voice-review']) {
    await page.addStyleTag({ path: path.join(root, 'css', asset + '.css') });
  }
  for (const width of [280, 320, 375, 390, 540, 600, 768]) {
    await page.setViewportSize({ width, height: 800 });
    const bounds = await page.evaluate(() => {
      const rect = selector => document.querySelector(selector).getBoundingClientRect().toJSON();
      return { row: rect('.ll-tools-compact-site-header__inner'), alphabet: rect('[data-ll-zza-slot]'),
        subtitle: rect('.ll-zza-subtitle'), language: rect('.ll-lang-switcher__summary'),
        recorder: rect('.zo-recorder-link'), review: rect('.ll-voice-launch') };
    });
    const { row, alphabet, recorder, review } = bounds;
    expect(bounds.subtitle.height).toBeGreaterThan(10);
    expect(bounds.subtitle.right <= bounds.language.left || bounds.subtitle.bottom <= bounds.language.top).toBeTruthy();
    expect(recorder.left).toBeCloseTo(row.left, 0);
    expect(review.right).toBeCloseTo(row.right, 0);
    expect(review.top).toBeCloseTo(recorder.top, 0);
    expect(review.top).toBeGreaterThanOrEqual(alphabet.bottom);
    expect(review.left).toBeGreaterThan(recorder.right);
    expect(Math.abs(review.width - recorder.width)).toBeLessThanOrEqual(1);
    for (const selector of ['.zo-recorder-link', '.ll-voice-launch']) {
      const fits = await page.locator(selector).evaluate(el => {
        const box = el.getBoundingClientRect();
        const label = el.querySelector('span').getBoundingClientRect();
        return box.height >= 44 && label.height <= 22 && label.left >= box.left && label.right <= box.right;
      });
      expect(fits, selector + ' at ' + width).toBe(true);
    }
  }
});
