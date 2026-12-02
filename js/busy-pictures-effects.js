(() => {
    'use strict';

    function crow(plane, scene, [x, y, width, height]) {
        const effect = document.createElement('div');
        effect.className = 'll-busy-rooster';
        effect.setAttribute('aria-hidden', 'true');
        effect.innerHTML = '<div class="ll-busy-rooster-patch"><img alt=""></div>'
            + '<svg class="ll-busy-rooster-call" viewBox="0 0 44 34">'
            + '<path d="M7 13 14 4M14 20l15-9M19 28l19-2"/></svg>';

        const patch = effect.firstElementChild;
        // Animate a soft-edged patch of the artwork so the painted rooster moves with its feet planted.
        const left = x - width * .27;
        const top = y - height * .28;
        const patchWidth = width * 1.54;
        const patchHeight = height * 1.4;
        Object.assign(patch.style, {
            left: left + '%', top: top + '%', width: patchWidth + '%', height: patchHeight + '%',
        });
        const picture = patch.firstElementChild;
        Object.assign(picture.style, {
            left: -left / patchWidth * 100 + '%',
            top: -top / patchHeight * 100 + '%',
            width: 10000 / patchWidth + '%',
            height: 10000 / patchHeight + '%',
            transformOrigin: (x + width * .55) + '% ' + (y + height * .98) + '%',
        });
        picture.src = scene.imageUrl;
        Object.assign(effect.lastElementChild.style, {
            left: (x + width * .89) + '%', top: (y - height * .23) + '%',
            width: width * .74 + '%', height: height * .57 + '%',
        });
        picture.addEventListener('animationend', () => effect.remove(), {once: true});
        plane.append(effect);
        return effect;
    }

    window.LLToolsBusyPicturesEffects = {crow};
})();
