const gameLoadingIndicator = '<span class="ll-game-loading-indicator" aria-hidden="true"><svg viewBox="0 0 24 24"></svg></span>';

function levelGameDialog(backUrl) {
  const cancel = backUrl ? '<a data-ll-level-game-cancel href="'+backUrl+'">Cancel</a>'
    : '<button type="button" data-ll-level-game-cancel>Cancel</button>';
  return '<dialog class="ll-level-game-loading" data-ll-level-game-loading aria-label="Preparing game...">'
    + '<div class="ll-game-popup">' + gameLoadingIndicator + '<span role="status">Preparing game...</span>'
    + cancel + '</div></dialog>';
}

module.exports = { gameLoadingIndicator, levelGameDialog };
