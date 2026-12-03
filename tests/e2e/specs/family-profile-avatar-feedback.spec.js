const {test, expect} = require('@playwright/test');
const path = require('node:path');

for (const reducedMotion of ['no-preference', 'reduce']) {
  test(`the child hears confirmation only after the chosen animal is saved (${reducedMotion})`, async ({page}) => {
    const origin = 'https://family.test';
    const animals = ['Panda', 'Fox', 'Lion'];
    const choices = selected => animals.map(label => ({
      value: label, label, symbol: label, selected: label === selected, available: true
    }));
    await page.emulateMedia({reducedMotion});
    await page.addInitScript(() => {
      window.feedback = [];
      window.LLToolsChildFeedback = {
        play: cue => window.feedback.push(cue),
        motionAllowed: () => window.matchMedia('(prefers-reduced-motion: no-preference)').matches
      };
      const animate = Element.prototype.animate;
      Element.prototype.animate = function (...args) {
        window.feedback.push(this.dataset.picture);
        return animate.apply(this, args);
      };
    });
    await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: `
      <section data-family-menu data-nonce="nonce" data-endpoint="/ajax" data-avatar-saved="Picture saved.">
        <details open>
          <summary>Change picture</summary>
          <form data-family-form="avatar" data-family-avatar-user="42">
            <fieldset>${animals.map(label => `<label><input type="radio" name="avatar" value="${label}" aria-label="${label}"
              ${label === 'Panda' ? 'checked' : ''}><span data-picture="${label}"><span data-family-choice-symbol>${label}</span></span></label>`).join('')}</fieldset>
            <button type="submit" data-family-avatar-retry hidden>Retry</button>
          </form>
        </details>
        <p data-family-status role="status"></p>
      </section>`}));
    await page.route(origin + '/ajax', route => {
      const name = new URLSearchParams(route.request().postData()).get('avatar');
      return route.fulfill(name === 'Fox'
        ? {status: 409, json: {success: false, data: {message: 'Already taken', choices: choices('Panda')}}}
        : {json: {success: true, data: {choices: choices('Lion')}}});
    });
    await page.goto(origin);
    await page.addScriptTag({path: path.resolve(__dirname, '../../../js/family-profiles.js')});
    await page.getByRole('radio', {name: 'Fox'}).click();
    await expect(page.getByRole('status')).toHaveText('Already taken');
    await expect(page.getByRole('radio', {name: 'Panda'})).toBeChecked();
    expect(await page.evaluate(() => window.feedback)).toEqual([]);
    await page.getByRole('radio', {name: 'Lion'}).click();
    await expect(page.getByRole('status')).toHaveText('Picture saved.');
    await expect(page.getByRole('radio', {name: 'Lion'})).toBeChecked();
    expect(await page.evaluate(() => window.feedback)).toEqual(reducedMotion === 'reduce' ? ['avatar'] : ['avatar', 'Lion']);
  });
}
