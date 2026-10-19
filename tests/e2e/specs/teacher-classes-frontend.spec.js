const { test: base, expect } = require('@playwright/test');
const { ensureLoggedIntoAdmin, hasAdminCredentials } = require('../helpers/admin');
const { installRequestGuard } = require('../helpers/request-guard');
const { teacherFixtureCleanup } = require('../helpers/teacher-fixture-cleanup');
const { runWpCliJson } = require('../helpers/wp-cli');
const { randomUUID } = require('node:crypto');
const path = require('node:path');

const test = base.extend({ teacherCleanup: teacherFixtureCleanup(cleanupTeacherTest) });

test.describe.configure({ timeout: 360000 });

function uniqueSuffix() {
  return `${Date.now()}-${Math.floor(Math.random() * 100000)}`;
}

async function installClipboardFallbackProbe(page) {
  await page.evaluate(() => {
    const blockedClipboard = {
      writeText: async (text) => {
        window.__llClipboardWriteTextAttempted = true;
        window.__llClipboardWriteTextValue = String(text || '');
        throw new Error('clipboard-write-blocked');
      }
    };

    try {
      Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: blockedClipboard
      });
    } catch (_) {
      Object.defineProperty(Navigator.prototype, 'clipboard', {
        configurable: true,
        get: () => blockedClipboard
      });
    }

    const originalExecCommand = typeof document.execCommand === 'function'
      ? document.execCommand.bind(document)
      : null;
    document.execCommand = (command) => {
      if (String(command).toLowerCase() === 'copy') {
        const active = document.activeElement;
        window.__llExecCommandCopyText = active && typeof active.value === 'string'
          ? active.value
          : '';
        return true;
      }

      return originalExecCommand ? originalExecCommand(command) : false;
    };
  });

  await expect.poll(() => page.evaluate(() => (
    !!navigator.clipboard &&
    typeof navigator.clipboard.writeText === 'function' &&
    typeof document.execCommand === 'function'
  ))).toBe(true);
}

function runTeacherFixture(action, fixtures, extra = {}) {
  const { seedRequest, ...state } = fixtures;
  const payload = Buffer.from(JSON.stringify({ ...seedRequest, fixtures: state, ...extra })).toString('base64');
  return runWpCliJson(['eval-file', path.resolve(__dirname, '../fixtures/seed-teacher-classes.php'), action, payload], { timeoutMs: 120000 });
}

function seedTeacherFixtures(owned, fixtures, records) {
  fixtures.fixtureToken = randomUUID();
  fixtures.seedRequest = { origin: owned.baseURL, token: fixtures.fixtureToken, adminLogin: process.env.LL_E2E_ADMIN_USER || '', records };
  owned.fixtures = fixtures;
  try {
    Object.assign(fixtures, runTeacherFixture('seed', fixtures).fixtures);
  } catch (error) {
    if (error && error.isWpCliUnavailable) {
      owned.fixtures = null; // ENOENT proves no fixture mutation ran.
      test.skip(true, 'WP-CLI is required for the owned teacher fixtures.');
    }
    throw error;
  }
  return fixtures;
}

function createTeacherFixtures(owned) {
  const suffix = uniqueSuffix();
  const fixtures = {
    password: `TeacherPass!${suffix}`,
    userId: 0,
    username: `e2e_teacher_${suffix.replace(/-/g, '_')}`,
    wordsetId: 0,
    wordsetSlug: `e2e-teacher-classes-${suffix}`
  };

  return seedTeacherFixtures(owned, fixtures, {
    terms: [{ key: 'wordsetId', taxonomy: 'wordset', name: `E2E Teacher Classes ${suffix}`, slug: fixtures.wordsetSlug }],
    users: [{ key: 'userId', login: fixtures.username, email: `${fixtures.username}@example.test`, password: fixtures.password, role: 'll_tools_teacher' }],
    words: []
  });
}

function createAdminAssignmentFixtures(owned) {
  const suffix = uniqueSuffix();
  const teacherUsername = `e2e_assign_teacher_${suffix.replace(/-/g, '_')}`;
  const learnerUsername = `e2e_assign_learner_${suffix.replace(/-/g, '_')}`;
  const learnerEmail = `${learnerUsername}@example.test`;
  const fixtures = {
    learnerEmail,
    learnerUserId: 0,
    learnerUsername,
    teacherUserId: 0,
    teacherUsername,
    wordsetId: 0,
    wordsetSlug: `e2e-teacher-assignment-${suffix}`
  };

  return seedTeacherFixtures(owned, fixtures, {
    terms: [{ key: 'wordsetId', taxonomy: 'wordset', name: `E2E Teacher Assignment ${suffix}`, slug: fixtures.wordsetSlug }],
    users: [
      { key: 'teacherUserId', login: teacherUsername, email: `${teacherUsername}@example.test`, password: `TeacherPass!${suffix}`, role: 'll_tools_teacher' },
      { key: 'learnerUserId', login: learnerUsername, email: learnerEmail, password: `LearnerPass!${suffix}`, role: 'll_tools_learner' }
    ],
    words: []
  });
}

function createTeacherClassProgressFixtures(owned) {
  const suffix = uniqueSuffix();
  const categoryName = `E2E Progress Category ${suffix}`;
  const fixtures = {
    categoryId: 0,
    categoryName,
    existingLearnerEmail: '',
    existingLearnerPassword: `LearnerPass!${suffix}`,
    existingLearnerUserId: 0,
    existingLearnerUsername: `e2e_progress_existing_${suffix.replace(/-/g, '_')}`,
    registeredLearnerEmail: '',
    registeredLearnerPassword: `LearnerPass!${suffix}`,
    registeredLearnerUsername: `e2e_progress_signup_${suffix.replace(/-/g, '_')}`,
    teacherPassword: `TeacherPass!${suffix}`,
    teacherUserId: 0,
    teacherUsername: `e2e_progress_teacher_${suffix.replace(/-/g, '_')}`,
    wordIds: [],
    wordTitles: Array.from({ length: 3 }, (_, index) => `E2E Progress Word ${index + 1} ${suffix}`),
    wordsetId: 0,
    wordsetSlug: `e2e-teacher-progress-${suffix}`
  };
  fixtures.existingLearnerEmail = `${fixtures.existingLearnerUsername}@example.test`;
  fixtures.registeredLearnerEmail = `${fixtures.registeredLearnerUsername}@example.test`;

  return seedTeacherFixtures(owned, fixtures, {
    terms: [
      { key: 'wordsetId', taxonomy: 'wordset', name: `E2E Teacher Progress ${suffix}`, slug: fixtures.wordsetSlug },
      { key: 'categoryId', taxonomy: 'word-category', name: categoryName, slug: `e2e-progress-category-${suffix}` }
    ],
    users: [
      { key: 'teacherUserId', login: fixtures.teacherUsername, email: `${fixtures.teacherUsername}@example.test`, password: fixtures.teacherPassword, role: 'll_tools_teacher' },
      { key: 'existingLearnerUserId', login: fixtures.existingLearnerUsername, email: fixtures.existingLearnerEmail, password: fixtures.existingLearnerPassword, role: 'll_tools_learner' }
    ],
    registeredUser: { login: fixtures.registeredLearnerUsername, email: fixtures.registeredLearnerEmail },
    words: fixtures.wordTitles.map((title) => ({ title }))
  });
}

function loginTargetMatches(currentUrl, targetPath) {
  try {
    const current = new URL(currentUrl);
    const target = new URL(targetPath, current.origin);
    if (current.pathname === target.pathname && current.search === target.search) {
      return true;
    }

    const wordsetSlug = target.searchParams.get('ll_wordset_page');
    if (!wordsetSlug) {
      return false;
    }

    const canonicalPath = `/wordsets/${wordsetSlug}/${target.searchParams.get('ll_wordset_view') === 'classes' ? 'classes/' : ''}`;
    if (decodeURIComponent(current.pathname) !== canonicalPath) {
      return false;
    }

    return current.searchParams.get('class_id') === target.searchParams.get('class_id');
  } catch (_) {
    return false;
  }
}

async function loginAsUser(page, username, password, targetPath) {
  await page.context().clearCookies();
  await page.goto(`/wp-login.php?redirect_to=${encodeURIComponent(targetPath)}`, {
    waitUntil: 'domcontentloaded'
  });

  await expect(page.locator('#loginform')).toBeVisible({ timeout: 30000 });
  await page.fill('#user_login', username);
  await page.fill('#user_pass', password);
  const targetNavigation = page.waitForURL(
    (url) => loginTargetMatches(url.toString(), targetPath),
    { timeout: 60000, waitUntil: 'commit' }
  ).then(() => null, (error) => error);
  await page.locator('#loginform').evaluate((form) => {
    HTMLFormElement.prototype.submit.call(form);
  });
  const navigationError = await targetNavigation;
  if (navigationError) {
    const cookies = await page.context().cookies();
    const authenticated = cookies.some((cookie) => cookie.name.startsWith('wordpress_logged_in_'));
    if (!authenticated) {
      throw navigationError;
    }
    await page.goto(targetPath, { waitUntil: 'commit', timeout: 90000 });
  }
  await page.waitForLoadState('domcontentloaded', { timeout: 60000 });
  await expect.poll(() => loginTargetMatches(page.url(), targetPath), { timeout: 60000 }).toBe(true);
}

async function deleteSelectedClass(page, className) {
  const selectedClass = page.locator('.ll-teacher-classes__list-card.is-selected').filter({
    has: page.getByRole('heading', { name: className, exact: true })
  });
  await expect(selectedClass).toBeVisible();
  const deleteForm = selectedClass.locator('form:has(input[name="action"][value="ll_tools_teacher_delete_class"])');
  await expect(deleteForm).toHaveCount(1);
  await Promise.all([
    page.waitForURL((url) => !url.searchParams.has('class_id') && url.searchParams.has('ll_tools_class_notice'), { timeout: 60000 }),
    deleteForm.evaluate((form) => HTMLFormElement.prototype.submit.call(form))
  ]);
  await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText(`Deleted class: ${className}`);
}

async function deleteClassFromAdmin(page, classId, className) {
  let normalizedClassId = String(classId || '');
  const normalizedClassName = String(className || '');
  if (!normalizedClassId && !normalizedClassName) {
    return;
  }
  if (normalizedClassId && !/^\d+$/.test(normalizedClassId)) {
    throw new Error('Teacher fixture cleanup received an invalid class ID.');
  }

  await page.context().clearCookies();
  const cleanupParams = new URLSearchParams({
    page: 'll-tools-teacher-classes'
  });
  if (normalizedClassId) {
    cleanupParams.set('class_id', normalizedClassId);
  }
  if (normalizedClassName) {
    cleanupParams.set('ll_tools_class_search', normalizedClassName);
  }
  const cleanupPath = `/wp-admin/admin.php?${cleanupParams.toString()}`;
  await ensureLoggedIntoAdmin(page, cleanupPath);

  let deleteForm = normalizedClassId
    ? page.locator(`form:has(input[name="action"][value="ll_tools_teacher_delete_class"]):has(input[name="class_id"][value="${normalizedClassId}"])`)
    : page.locator('tr').filter({
      has: page.getByText(normalizedClassName, { exact: true })
    }).locator('form:has(input[name="action"][value="ll_tools_teacher_delete_class"])');

  if ((await deleteForm.count()) === 0) {
    if (normalizedClassId) {
      const selectedClassIdMarkers = page.locator(`input[name="class_id"][value="${normalizedClassId}"]`);
      if ((await selectedClassIdMarkers.count()) > 0) {
        throw new Error('Teacher fixture class still exists outside the bounded class search results.');
      }
    }
    await expect(page.getByText('No classes match your search.', { exact: true })).toBeVisible();
    return;
  }
  await expect(deleteForm).toHaveCount(1);
  if (!normalizedClassId) {
    normalizedClassId = await deleteForm.locator('input[name="class_id"]').inputValue();
    if (!/^\d+$/.test(normalizedClassId)) {
      throw new Error('Teacher fixture cleanup could not recover a valid class ID.');
    }
    deleteForm = page.locator(`form:has(input[name="action"][value="ll_tools_teacher_delete_class"]):has(input[name="class_id"][value="${normalizedClassId}"])`);
    await expect(deleteForm).toHaveCount(1);
  }

  await Promise.all([
    page.waitForURL((url) => (
      !url.searchParams.has('class_id')
      && url.searchParams.get('ll_tools_teacher_notice_type') === 'success'
    ), { timeout: 60000 }),
    deleteForm.evaluate((form) => HTMLFormElement.prototype.submit.call(form))
  ]);
  await expect(page.locator('.notice-success')).toContainText(`Deleted class: ${normalizedClassName}`);
}

async function cleanupTeacherTest(page, classId, className, fixtures) {
  const cleanupErrors = [];
  const verified = runTeacherFixture('inspect', fixtures, { classId, className });
  try {
    if (verified.classId) await deleteClassFromAdmin(page, String(verified.classId), className);
  } catch (error) {
    cleanupErrors.push(error);
  }
  try {
    runTeacherFixture('cleanup', fixtures, { classId, className });
  } catch (error) {
    cleanupErrors.push(error);
  }

  if (cleanupErrors.length === 0) {
    return;
  }
  throw new AggregateError(cleanupErrors, 'Teacher class cleanup failed.');
}

async function registerLearnerFromSignupLink(page, signupUrl, learner) {
  const guard = installRequestGuard({ mode: 'registration-mail', username: learner.username, email: learner.email, fixtureToken: learner.fixtureToken });
  try {
    await guard.verify(page);
    await page.context().clearCookies();
    await page.goto(signupUrl, { waitUntil: 'domcontentloaded' });

    const registerForm = page.locator('form:has(input[name="action"][value="ll_tools_register_learner"])');
    await expect(registerForm).toBeVisible({ timeout: 60000 });
    await registerForm.locator('input[name="user_email"]').fill(learner.email);
    await registerForm.locator('input[name="user_login"]').fill(learner.username);
    await registerForm.locator('input[name="user_pass"]').fill(learner.password);

    const left = Number(await registerForm.locator('input[name="ll_tools_register_math_left"]').inputValue());
    const right = Number(await registerForm.locator('input[name="ll_tools_register_math_right"]').inputValue());
    await registerForm.locator('input[name="ll_tools_register_math_answer"]').fill(String(left + right));
    await page.waitForTimeout(3200);
    await registerForm.evaluate((form, token) => {
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = 'll_e2e_guard_token'; input.value = token;
      form.appendChild(input);
    }, guard.token);

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('ll_tools_class_notice'), { timeout: 60000 }),
      registerForm.locator('button[type="submit"]').click()
    ]);

    await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText('You joined', { timeout: 60000 });
  } finally { guard.cleanup(); }
}

function rememberRegisteredLearnerId(fixtures) {
  const inspected = runTeacherFixture('inspect', fixtures).fixtures;
  if (!inspected || !inspected.registeredLearnerUserId) {
    throw new Error(`Unable to find registered learner ${fixtures.registeredLearnerUsername}.`);
  }
  fixtures.registeredLearnerUserId = inspected.registeredLearnerUserId;
}

async function recordLearnerProgress(page, fixtures, learner, wordIds, practiceResults = []) {
  const wordsetPath = `/?ll_wordset_page=${encodeURIComponent(fixtures.wordsetSlug)}`;
  await loginAsUser(page, learner.username, learner.password, wordsetPath);
  await expect(page.locator('[data-ll-wordset-page]')).toBeVisible({ timeout: 60000 });
  await page.waitForFunction(() => {
    const config = window.llWordsetPageData || {};
    return !!(config.ajaxUrl && config.nonce);
  }, null, { timeout: 60000 });

  const result = await page.evaluate(async ({ categoryId, eventWordIds, resultPayloads, wordsetId }) => {
    const config = window.llWordsetPageData || {};
    if (!config.ajaxUrl || !config.nonce) {
      return { ok: false, message: 'missing-progress-config' };
    }

    const createdAt = new Date().toISOString();
    const events = eventWordIds.map((wordId, index) => ({
      event_uuid: `e2e-${Date.now()}-${Math.floor(Math.random() * 100000)}-${index}`,
      event_type: 'word_exposure',
      mode: 'practice',
      word_id: wordId,
      category_id: categoryId,
      wordset_id: wordsetId,
      client_created_at: createdAt
    }));
    resultPayloads.forEach((practiceResult, index) => {
      events.push({
        event_uuid: `e2e-result-${Date.now()}-${Math.floor(Math.random() * 100000)}-${index}`,
        event_type: 'mode_session_complete',
        mode: 'practice',
        category_id: categoryId,
        wordset_id: wordsetId,
        client_created_at: createdAt,
        payload: {
          category_ids: [categoryId],
          result: {
            schema: 1,
            kind: 'practice_first_try',
            score_given: practiceResult.scoreGiven,
            score_maximum: practiceResult.scoreMaximum,
            score_basis: 'first_try_distinct_words'
          }
        }
      });
    });

    const params = new URLSearchParams();
    params.set('action', 'll_user_study_progress_batch');
    params.set('nonce', config.nonce);
    params.set('wordset_id', String(wordsetId));
    params.append('category_ids[]', String(categoryId));
    params.set('events', JSON.stringify(events));

    const response = await fetch(config.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: params.toString()
    });
    const data = await response.json().catch(() => null);

    return {
      ok: response.ok && data && data.success === true,
      status: response.status,
      data
    };
  }, {
    categoryId: fixtures.categoryId,
    eventWordIds: wordIds,
    resultPayloads: practiceResults,
    wordsetId: fixtures.wordsetId
  });

  if (!result.ok) {
    throw new Error(`Failed to seed learner progress: HTTP ${result.status || 'unknown'} ${JSON.stringify(result.data || result.message)}`);
  }

  expect(result.data.data.stats.processed).toBe(wordIds.length + practiceResults.length);
}

test('teacher can create a frontend class and stays on the new class', async ({ page, teacherCleanup }) => {
  test.skip(!hasAdminCredentials(), 'LL_E2E_ADMIN_USER and LL_E2E_ADMIN_PASS are required for teacher class E2E tests.');

  let fixtures = null;
  let classId = '';
  const className = `E2E Teacher Frontend Class ${uniqueSuffix()}`;
  teacherCleanup.className = className;

  try {
    fixtures = await createTeacherFixtures(teacherCleanup);
    const classesPath = `/?ll_wordset_page=${encodeURIComponent(fixtures.wordsetSlug)}&ll_wordset_view=classes`;

    await loginAsUser(page, fixtures.username, fixtures.password, classesPath);

    const root = page.locator('[data-ll-teacher-classes]');
    await expect(root).toBeVisible({ timeout: 60000 });
    await expect(root.getByRole('heading', { name: 'New class', exact: true })).toBeVisible();
    await expect(root.getByText('Create a class to start inviting learners.')).toBeVisible();

    const createForm = root.locator('form:has(input[name="action"][value="ll_tools_teacher_create_class"])');
    await expect(createForm).toHaveCount(1);
    await expect(createForm.locator('input[name="ll_tools_teacher_class_wordset_id"]')).toHaveValue(String(fixtures.wordsetId));
    await createForm.locator('input[name="ll_tools_teacher_class_name"]').fill(className);

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('class_id'), { timeout: 60000 }),
      createForm.getByRole('button', { name: 'Create class' }).click()
    ]);
    classId = new URL(page.url()).searchParams.get('class_id') || '';
    expect(classId).not.toBe('');

    await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText(`Created class: ${className}`);
    await expect(root.locator('.ll-teacher-classes__list-card.is-selected').getByRole('heading', { name: className, exact: true })).toBeVisible();
    await expect(root.locator('.ll-teacher-classes__detail').getByRole('heading', { name: className, exact: true })).toBeVisible();
    await expect(root.locator('.ll-teacher-classes__detail')).toContainText('No learners have joined this class yet.');

    const signupInput = root.locator('.ll-teacher-classes__input--code');
    const signupUrl = await signupInput.inputValue();
    expect(signupUrl).toContain('ll_tools_class_invite');
    await installClipboardFallbackProbe(page);
    const copyButton = root.locator('[data-ll-copy-target]').first();
    await copyButton.click();
    await expect(copyButton).toHaveText('Copied');
    await expect.poll(() => page.evaluate(() => window.__llClipboardWriteTextAttempted === true)).toBe(true);
    await expect.poll(() => page.evaluate(() => window.__llExecCommandCopyText || '')).toBe(signupUrl);

    await deleteSelectedClass(page, className);
    await expect(root.getByText('Create a class to start inviting learners.')).toBeVisible({ timeout: 60000 });
    classId = '';
  } finally {
    teacherCleanup.classId = classId;
  }
});

test('legacy Classes admin preserves bounded search state across deletion', async ({ page, teacherCleanup }) => {
  test.skip(!hasAdminCredentials(), 'LL_E2E_ADMIN_USER and LL_E2E_ADMIN_PASS are required for teacher class E2E tests.');

  let fixtures = null;
  let classId = '';
  const className = `E2E Legacy Admin Class ${uniqueSuffix()}`;
  teacherCleanup.className = className;

  try {
    fixtures = await createTeacherFixtures(teacherCleanup);
    const classesPath = `/?ll_wordset_page=${encodeURIComponent(fixtures.wordsetSlug)}&ll_wordset_view=classes`;
    await loginAsUser(page, fixtures.username, fixtures.password, classesPath);

    const frontendRoot = page.locator('[data-ll-teacher-classes]');
    const createForm = frontendRoot.locator('form:has(input[name="action"][value="ll_tools_teacher_create_class"])');
    await createForm.locator('input[name="ll_tools_teacher_class_name"]').fill(className);
    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('class_id'), { timeout: 60000 }),
      createForm.getByRole('button', { name: 'Create class' }).click()
    ]);
    classId = new URL(page.url()).searchParams.get('class_id') || '';
    expect(classId).not.toBe('');

    await page.context().clearCookies();
    const adminPath = `/wp-admin/admin.php?page=ll-tools-teacher-classes&class_id=${encodeURIComponent(classId)}`;
    await ensureLoggedIntoAdmin(page, adminPath);

    const classSearch = page.locator('form:has(input[name="ll_tools_class_search"])');
    await expect(classSearch).toHaveCount(1);
    await expect(page.locator('form:has(input[name="ll_tools_account_search"])')).toHaveCount(1);
    await classSearch.locator('input[name="ll_tools_class_search"]').fill(className);
    await Promise.all([
      page.waitForURL((url) => url.searchParams.get('ll_tools_class_search') === className, { timeout: 60000 }),
      classSearch.getByRole('button', { name: 'Search' }).click()
    ]);
    await expect(page.locator('table.widefat').filter({ hasText: className })).toBeVisible();

    const accountSearch = page.locator('form:has(input[name="ll_tools_account_search"])');
    await accountSearch.locator('input[name="ll_tools_account_search"]').fill(fixtures.username);
    await Promise.all([
      page.waitForURL((url) => (
        url.searchParams.get('ll_tools_class_search') === className
        && url.searchParams.get('ll_tools_account_search') === fixtures.username
      ), { timeout: 60000 }),
      accountSearch.getByRole('button', { name: 'Search' }).click()
    ]);

    const assignTeacherForm = page.locator('form:has(input[name="action"][value="ll_tools_teacher_assign_class_teacher"])');
    await expect(assignTeacherForm.locator(`option[value="${fixtures.userId}"]`)).toHaveCount(1);
    const deleteForm = page.locator(`form:has(input[name="action"][value="ll_tools_teacher_delete_class"]):has(input[name="class_id"][value="${classId}"])`);
    const redirectUrl = new URL(await deleteForm.locator('input[name="ll_tools_teacher_redirect_to"]').inputValue());
    expect(redirectUrl.searchParams.get('ll_tools_class_search')).toBe(className);
    expect(redirectUrl.searchParams.get('ll_tools_account_search')).toBe(fixtures.username);

    await Promise.all([
      page.waitForURL((url) => (
        !url.searchParams.has('class_id')
        && url.searchParams.get('ll_tools_teacher_notice_type') === 'success'
      ), { timeout: 60000 }),
      deleteForm.evaluate((form) => HTMLFormElement.prototype.submit.call(form))
    ]);
    await expect(page.locator('.notice-success')).toContainText(`Deleted class: ${className}`);
    await expect(page.locator('table.widefat').filter({ hasText: className })).toHaveCount(0);
    await expect(page.getByText('No classes match your search.', { exact: true })).toBeVisible();
    classId = '';
  } finally {
    teacherCleanup.classId = classId;
  }
});

test('signup invite feeds class progress sorting and learner removal', async ({ page, teacherCleanup }) => {
  test.skip(!hasAdminCredentials(), 'LL_E2E_ADMIN_USER and LL_E2E_ADMIN_PASS are required for teacher class E2E tests.');

  let fixtures = null;
  let classId = '';
  const className = `E2E Progress Signup Class ${uniqueSuffix()}`;
  teacherCleanup.className = className;

  try {
    fixtures = await createTeacherClassProgressFixtures(teacherCleanup);
    const classesPath = `/?ll_wordset_page=${encodeURIComponent(fixtures.wordsetSlug)}&ll_wordset_view=classes`;
    const selectedClassPath = () => `${classesPath}&class_id=${encodeURIComponent(classId)}`;

    await loginAsUser(page, fixtures.teacherUsername, fixtures.teacherPassword, classesPath);

    const root = page.locator('[data-ll-teacher-classes]');
    await expect(root).toBeVisible({ timeout: 60000 });

    const createForm = root.locator('form:has(input[name="action"][value="ll_tools_teacher_create_class"])');
    await expect(createForm).toHaveCount(1);
    await createForm.locator('input[name="ll_tools_teacher_class_name"]').fill(className);

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('class_id'), { timeout: 60000 }),
      createForm.getByRole('button', { name: 'Create class' }).click()
    ]);

    classId = new URL(page.url()).searchParams.get('class_id') || '';
    expect(classId).not.toBe('');
    await expect(root.locator('.ll-teacher-classes__detail').getByRole('heading', { name: className, exact: true })).toBeVisible();

    const signupUrl = await root.locator('.ll-teacher-classes__input--code').inputValue();
    expect(signupUrl).toContain('ll_tools_class_invite');
    await registerLearnerFromSignupLink(page, signupUrl, {
      email: fixtures.registeredLearnerEmail,
      password: fixtures.registeredLearnerPassword,
      username: fixtures.registeredLearnerUsername,
      fixtureToken: fixtures.fixtureToken
    });
    await rememberRegisteredLearnerId(fixtures);

    await page.context().clearCookies();
    await ensureLoggedIntoAdmin(page, '/wp-admin/');
    await page.goto(selectedClassPath(), { waitUntil: 'domcontentloaded' });
    await expect(root).toBeVisible({ timeout: 60000 });

    const assignForm = root.locator('form:has(input[name="action"][value="ll_tools_teacher_assign_class_student"])');
    await expect(assignForm).toHaveCount(1);
    await assignForm.locator('select[name="ll_tools_teacher_assign_user_id"]').selectOption(String(fixtures.existingLearnerUserId));

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('ll_tools_class_notice') && url.searchParams.get('class_id') === classId, { timeout: 60000 }),
      assignForm.getByRole('button', { name: 'Add learner' }).click()
    ]);
    await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText('Added');

    await recordLearnerProgress(page, fixtures, {
      password: fixtures.registeredLearnerPassword,
      username: fixtures.registeredLearnerUsername
    }, fixtures.wordIds, [
      { scoreGiven: 2, scoreMaximum: 3 },
      { scoreGiven: 1, scoreMaximum: 3 }
    ]);
    await recordLearnerProgress(page, fixtures, {
      password: fixtures.existingLearnerPassword,
      username: fixtures.existingLearnerUsername
    }, fixtures.wordIds.slice(0, 1), [
      { scoreGiven: 1, scoreMaximum: 1 }
    ]);

    await loginAsUser(page, fixtures.teacherUsername, fixtures.teacherPassword, selectedClassPath());
    await expect(root).toBeVisible({ timeout: 60000 });
    const detail = root.locator('.ll-teacher-classes__detail');
    await expect(detail).toContainText(fixtures.registeredLearnerEmail);
    await expect(detail).toContainText(fixtures.existingLearnerEmail);
    await expect(root.locator('.ll-teacher-classes__list-card.is-selected')).toContainText('2 students');

    const table = root.locator('[data-ll-teacher-classes-progress-table]');
    await expect(table).toBeVisible();
    await expect(table.locator('tbody tr')).toHaveCount(2);
    const registeredLearnerRow = table.locator('tbody tr').filter({
      has: page.getByText(fixtures.registeredLearnerEmail, { exact: true })
    });
    const existingLearnerRow = table.locator('tbody tr').filter({
      has: page.getByText(fixtures.existingLearnerEmail, { exact: true })
    });
    const latestPracticeSort = table.locator('[data-ll-teacher-classes-sort="latest_practice"]');
    const attemptsSort = table.locator('[data-ll-teacher-classes-sort="practice_attempts_30d"]');
    const latestPracticeColumnIndex = await latestPracticeSort.evaluate((button) => button.closest('th').cellIndex);
    const attemptsColumnIndex = await attemptsSort.evaluate((button) => button.closest('th').cellIndex);

    await expect(registeredLearnerRow.locator('td').nth(latestPracticeColumnIndex)).toContainText('1 / 3 (33.3%)');
    await expect(existingLearnerRow.locator('td').nth(latestPracticeColumnIndex)).toContainText('1 / 1 (100%)');
    await expect(registeredLearnerRow.locator('td').nth(latestPracticeColumnIndex).locator('time')).toContainText('Recorded ');
    await expect(registeredLearnerRow.locator('td').nth(latestPracticeColumnIndex).locator('time')).toHaveAttribute(
      'datetime',
      /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/
    );
    await expect(registeredLearnerRow.locator('td').nth(attemptsColumnIndex)).toHaveText('2');
    await expect(existingLearnerRow.locator('td').nth(attemptsColumnIndex)).toHaveText('1');

    await latestPracticeSort.focus();
    await expect(latestPracticeSort).toBeFocused();
    await latestPracticeSort.press('Enter');
    await expect(latestPracticeSort).toBeFocused();
    await expect(table).toHaveAttribute('data-sort-key', 'latest_practice');
    await expect(table).toHaveAttribute('data-sort-direction', 'desc');
    await expect(latestPracticeSort.locator('xpath=ancestor::th[1]')).toHaveAttribute('aria-sort', 'descending');
    await expect(table.locator('tbody tr').first()).toContainText(fixtures.existingLearnerEmail);

    await attemptsSort.focus();
    await expect(attemptsSort).toBeFocused();
    await attemptsSort.press('Enter');
    await expect(attemptsSort).toBeFocused();
    await expect(table).toHaveAttribute('data-sort-key', 'practice_attempts_30d');
    await expect(table).toHaveAttribute('data-sort-direction', 'desc');
    await expect(attemptsSort.locator('xpath=ancestor::th[1]')).toHaveAttribute('aria-sort', 'descending');
    await expect(latestPracticeSort.locator('xpath=ancestor::th[1]')).toHaveAttribute('aria-sort', 'none');
    await expect(table.locator('tbody tr').first()).toContainText(fixtures.registeredLearnerEmail);

    const roundsSort = table.locator('[data-ll-teacher-classes-sort="rounds_30d"]');
    const roundsColumnIndex = await roundsSort.evaluate((button) => {
      const header = button.closest('th');
      return header ? header.cellIndex : -1;
    });
    expect(roundsColumnIndex).toBeGreaterThanOrEqual(0);
    await table.locator('tbody').evaluate((tbody, unavailableColumnIndex) => {
      const columnCount = tbody.closest('table').tHead.rows[0].cells.length;
      const unavailableRow = document.createElement('tr');
      unavailableRow.setAttribute('data-test-unavailable-row', '1');
      for (let index = 0; index < columnCount; index += 1) {
        unavailableRow.appendChild(document.createElement('td'));
      }
      unavailableRow.cells[0].textContent = 'Unavailable learner';
      unavailableRow.cells[unavailableColumnIndex].setAttribute('data-sort-value', '');
      unavailableRow.cells[unavailableColumnIndex].textContent = 'Unavailable';
      tbody.appendChild(unavailableRow);
    }, roundsColumnIndex);
    await roundsSort.click();
    await expect(table).toHaveAttribute('data-sort-key', 'rounds_30d');
    await expect(table).toHaveAttribute('data-sort-direction', 'desc');
    await expect(table.locator('tbody tr').first()).toContainText(fixtures.registeredLearnerEmail);
    await expect(table.locator('tbody tr').first().locator('td').nth(roundsColumnIndex)).toHaveText('3');
    await expect(table.locator('tbody tr').nth(1).locator('td').nth(roundsColumnIndex)).toHaveText('1');
    await expect(table.locator('tbody tr').last()).toHaveAttribute('data-test-unavailable-row', '1');
    await roundsSort.click();
    await expect(table).toHaveAttribute('data-sort-direction', 'asc');
    await expect(table.locator('tbody tr').last()).toHaveAttribute('data-test-unavailable-row', '1');

    const removeForm = existingLearnerRow.locator('form:has(input[name="action"][value="ll_tools_teacher_remove_class_student"])');
    await expect(removeForm).toHaveCount(1);

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('ll_tools_class_notice') && url.searchParams.get('class_id') === classId, { timeout: 60000 }),
      removeForm.evaluate((form) => HTMLFormElement.prototype.submit.call(form))
    ]);

    await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText('Removed');
    await expect(detail).toContainText(fixtures.registeredLearnerEmail);
    await expect(detail).not.toContainText(fixtures.existingLearnerEmail);
    await expect(root.locator('.ll-teacher-classes__list-card.is-selected')).toContainText('1 student');
    await expect(table.locator('tbody tr')).toHaveCount(1);

    await deleteSelectedClass(page, className);
    await expect(root.getByText('Create a class to start inviting learners.')).toBeVisible({ timeout: 60000 });
    classId = '';
  } finally {
    teacherCleanup.classId = classId;
  }
});

test('admin can assign an existing learner from frontend classes', async ({ page, teacherCleanup }) => {
  test.skip(!hasAdminCredentials(), 'LL_E2E_ADMIN_USER and LL_E2E_ADMIN_PASS are required for teacher class E2E tests.');

  let fixtures = null;
  let classId = '';
  const className = `E2E Direct Assignment Class ${uniqueSuffix()}`;
  teacherCleanup.className = className;

  try {
    fixtures = await createAdminAssignmentFixtures(teacherCleanup);
    const classesPath = `/?ll_wordset_page=${encodeURIComponent(fixtures.wordsetSlug)}&ll_wordset_view=classes`;

    await ensureLoggedIntoAdmin(page, '/wp-admin/');
    await page.goto(classesPath, { waitUntil: 'domcontentloaded' });

    const root = page.locator('[data-ll-teacher-classes]');
    await expect(root).toBeVisible({ timeout: 60000 });

    const createForm = root.locator('form:has(input[name="action"][value="ll_tools_teacher_create_class"])');
    await expect(createForm).toHaveCount(1);
    await expect(createForm.locator('input[name="ll_tools_teacher_class_wordset_id"]')).toHaveValue(String(fixtures.wordsetId));
    await createForm.locator('input[name="ll_tools_teacher_class_name"]').fill(className);

    const teacherSelect = createForm.locator('select[name="ll_tools_teacher_class_teacher_user_id"]');
    if ((await teacherSelect.count()) > 0) {
      await teacherSelect.selectOption(String(fixtures.teacherUserId));
    }

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('class_id'), { timeout: 60000 }),
      createForm.getByRole('button', { name: 'Create class' }).click()
    ]);

    classId = new URL(page.url()).searchParams.get('class_id') || '';
    expect(classId).not.toBe('');
    await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText(`Created class: ${className}`);

    const detail = root.locator('.ll-teacher-classes__detail');
    await expect(detail.getByRole('heading', { name: className, exact: true })).toBeVisible();
    await expect(root.getByRole('heading', { name: 'Add existing learner', exact: true })).toBeVisible();

    const assignForm = root.locator('form:has(input[name="action"][value="ll_tools_teacher_assign_class_student"])');
    await expect(assignForm).toHaveCount(1);
    await expect(assignForm.locator('input[name="class_id"]')).toHaveValue(classId);
    await assignForm.locator('select[name="ll_tools_teacher_assign_user_id"]').selectOption(String(fixtures.learnerUserId));

    await Promise.all([
      page.waitForURL((url) => url.searchParams.has('ll_tools_class_notice') && url.searchParams.get('class_id') === classId, { timeout: 60000 }),
      assignForm.getByRole('button', { name: 'Add learner' }).click()
    ]);

    await expect(page.locator('.ll-wordset-progress-reset-notice--success')).toContainText('Added');
    await expect(detail).toContainText(fixtures.learnerEmail);
    await expect(root.locator('.ll-teacher-classes__table')).toBeVisible();
    await expect(root.locator('.ll-teacher-classes__list-card.is-selected')).toContainText('1 student');
    const remainingAssignSelect = root.locator('select[name="ll_tools_teacher_assign_user_id"]');
    if ((await remainingAssignSelect.count()) > 0) {
      await expect(remainingAssignSelect).not.toContainText(fixtures.learnerEmail);
    } else {
      await expect(root.getByText('No eligible learner accounts are currently available to assign.')).toBeVisible();
    }

    await deleteSelectedClass(page, className);
    await expect(root.getByText('Create a class to start inviting learners.')).toBeVisible({ timeout: 60000 });
    classId = '';
  } finally {
    teacherCleanup.classId = classId;
  }
});
