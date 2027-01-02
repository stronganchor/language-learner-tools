const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { levelGameDialog } = require('../helpers/level-game-handoff');
const root = path.resolve(__dirname, '../../..');
const labels = Object.fromEntries([...fs.readFileSync(path.join(root, 'includes/lib/wordset-level-labels.php'), 'utf8')
  .matchAll(/'([a-zA-Z]+)' => (?:__|_x)\((['"])(.*?)\2/g)].map(match => [match[1], match[3]]));
const categories = Array.from({ length: 16 }, (_, index) => ({
  id: index + 1, name: index === 14 ? 'Everyday Expressions' : 'Lesson ' + (index + 1),
  url: '/lesson/' + (index + 1), count: 10, learning_supported: true, preview: []
}));
const firstLevel = categories.slice(0, 14).map(item => item.id);
const quizModes = {learning:'Learn',practice:'Practice',listening:'Listen','self-check':'Self Check',gender:'Gender'};
const groups = [
  {level:1,categoryIds:firstLevel,contentIds:[],nextId:1,practiceId:1},
  {level:2,categoryIds:[15],contentIds:[],nextId:15,practiceId:15}
];
const base = 'https://wordset-levels.test';
const searchIcon = fs.readFileSync(path.join(root, 'includes/pages/wordset-pages.php'), 'utf8')
  .match(/<svg class="ll-wordset-progress-search__icon".*?<\/svg>/s)[0];
const practiceIcon = fs.readFileSync(path.join(root, 'media/practice-symbol.svg'), 'utf8');
const listeningIcon = fs.readFileSync(path.join(root, 'media/listening-symbol.svg'), 'utf8');
const day = '2026-11-30';

function goal(reason,target,done=0,focus) {
  return {reason,target,done,count:Math.max(0,target-done),...(focus ? {focus} : {})};
}

function dailyReview(...goals) {
  return {day,goals};
}

function dailyBoard(page) {
  return page.locator('[data-ll-daily-goals]');
}

function dailyTile(page,reason='due') {
  return dailyBoard(page).locator('[data-ll-daily-goal="'+reason+'"]');
}

async function expectDailyCount(tile,done,target) {
  if (done >= target) {
    await expect(tile).toHaveClass(/is-complete/);
    await expect(tile).toHaveAccessibleName(new RegExp(done + ' of ' + target));
    await expect(tile.locator('[data-ll-daily-count]')).toBeHidden();
  } else {
    await expect(tile.locator('[data-ll-daily-count]')).toHaveText(done + ' / ' + target);
  }
}

async function paletteColor(locator, property) {
  return locator.evaluate((el, property) => {
    const sample = document.createElement('span');
    sample.style.color = 'var(' + property + ')';
    el.append(sample);
    const color = getComputedStyle(sample).color;
    sample.remove();
    return color;
  }, property);
}

// Model the signed page's bootstrap from the browser's actual cookie. PHP integration
// tests cover the first-paint markup and rejection of individual malformed fields.
function dailyLayoutFromCookie(cookie, siteDay, resetIn = 3600) {
  let raw;
  try { raw = decodeURIComponent(cookie?.value || ''); } catch { return null; }
  const [savedDay, pending, tokens] = raw.split('|');
  if (savedDay !== siteDay || !/^\d+$/.test(pending) || !tokens) return null;
  const completed = [];
  for (const token of tokens.split(',')) {
    const match = /^(orthography|due|learn|working|hard|starred|gender|least_recent|mastered|self_check):(\d+):(\d+)$/.exec(token);
    if (!match || Number(match[2]) < Number(match[3]) || !Number(match[3])) return null;
    const [, reason, done, target] = match;
    completed.push({ reason: reason === 'mastered' ? 'least_recent' : reason, done: Number(done), target: Number(target),
      ...(reason === 'mastered' ? { focus: 'mastered' } : {}) });
  }
  return { day: savedDay, resetIn, pending: Number(pending), completed };
}

async function mount(page, options = {}) {
  const catalog = options.categories || categories;
  const ids = catalog.map(item => item.id);
  const modeNames=options.modeLabels || quizModes;
  const reqs = [];
  const summaryRow = {total:10,mastered:3,working:2,new:5,due:2,hard:1,starred:3,last_studied_at:'2026-09-02 12:00:00',
    next_category_id:1,learn_word_count:5,practice_category_id:2,due_category_id:3,days:30};
  const config = {view:'main',wordsetId:77,ajaxUrl:'/ajax',nonce:'',categories:catalog,isLoggedIn:!!options.signed,
    curriculumLevels:{levels:options.groups || groups,nonce:'nonce',token:'scope',i18n:{...labels,...options.levelLabels},
      games:options.games,gamesUrl:options.games ? '/games/' : undefined},
    state:{category_ids:ids},gender:{enabled:true,options:['Masculine','Feminine']},
    i18n:{selectAll:'Select all',deselectAll:'Deselect all',selectCategoryAria:'Select %s',selectionWordsOnly:'%d words',repeatLabel:'Repeat',nextSetLabel:'Next Set',modeCategoryAria:'%1$s: %2$s',quizModesTitle:options.quizTitle || 'Quiz modes',
      analyticsMastered:labels.mastered,analyticsStudied:labels.working,analyticsNew:labels.unseen,
      modeLearning:modeNames.learning,modePractice:modeNames.practice,modeListening:modeNames.listening,modeSelfCheck:modeNames['self-check'],modeGender:modeNames.gender},
    modeLabels:modeNames};
  if (options.progressMini) config.summaryCounts={mastered:2627,studied:178,new:37,starred:523,hard:42};
  if (options.sort) config.initialMainCategorySort = options.sort;
  if (options.lessonActivityIcons) {
    config.lessonActivityIcons = options.lessonActivityIcons;
    config.i18n.playLessonActivity = 'Play %s';
  }
  if (options.recoveryScope) config.curriculumLevels.recoveryScope=options.recoveryScope;
  if (options.exerciseOnly) config.curriculumLevels.levels=groups.map(group => group.level === 2 ? {...group,nextId:0} : group);
  if (options.completionHistory) config.curriculumLevels.completionHistory=options.completionHistory;
  if (options.modeUi) config.modeUi=options.modeUi;
  if (options.transcriptionReview) {
    config.curriculumLevels.transcriptionReviewNonce = 'transcript-editor';
    config.curriculumLevels.transcriptionReviewPrimeAudio = '/orthography-prime.mp3';
  }
  if (options.previews) config.categories=catalog.map(cat=>({...cat,preview:(options.previews[cat.id] || []).map(url=>({type:'image',url}))}));
  if (options.catalogNonce) config.nonce='catalog';
  const files = {
    '/jquery.js': fs.readFileSync(require.resolve('jquery'),'utf8'),
    '/loader.js': fs.readFileSync(path.join(root,'js/flashcard-widget/loader.js'),'utf8'),
    '/assets.js': options.deferredQuizLoader && fs.readFileSync(path.join(root,'js/flashcard-asset-loader.js'),'utf8'),
    '/transcription-review.js': options.transcriptionReview && fs.readFileSync(path.join(root,'js/daily-transcription-review.js'),'utf8'),
    '/levels.js': fs.readFileSync(path.join(root,'js/wordset-levels.js'),'utf8'),
    '/main.js': fs.readFileSync(path.join(root,'js/wordset-pages.js'),'utf8'),
    '/core.css': fs.readFileSync(path.join(root,'css/language-learner-tools.css'),'utf8'),
    '/catalog.css': fs.readFileSync(path.join(root,'css/wordset-pages.css'),'utf8'),
    '/levels.css': fs.readFileSync(path.join(root,'css/wordset-levels.css'),'utf8')
  };
  function existing(item, preview='') {
    const modes = Array.isArray(options.previewActions) ? options.previewActions : ['listening'];
    const actions = options.previewActions ? '<div class="ll-wordset-card__quiz-actions" data-ll-self-check-supported="'+(modes.includes('self-check')?'1':'0')+'">' + modes.map(mode => {
      const icon = options.modeUi?.[mode]?.svg;
      const content = icon ? '<span class="ll-wordset-card__quiz-icon" aria-hidden="true">' + icon + '</span>' : quizModes[mode];
      return '<button type="button" class="ll-wordset-card__quiz-btn" data-ll-wordset-category-mode data-cat-id="' + item.id +
        '" data-mode="' + mode + '" aria-label="' + quizModes[mode] + ': ' + item.name + '">' + content + '</button>';
    }).join('') + '</div>' : '';
    const progress = options.young || options.middle
      ? '<div class="ll-wordset-card__progress ll-wordset-card__progress-stars" data-ll-lesson-progress-stars role="meter" aria-label="Progress" aria-valuemin="0" aria-valuemax="5" aria-valuenow="0">'
        + '<span class="ll-wordset-card__progress-star" aria-hidden="true"></span>'.repeat(5) + '</div>'
      : options.previewActions ? '<details class="ll-wordset-card__progress"><summary class="ll-wordset-card__progress-toggle">Progress</summary></details>' : '';
    const media=preview ? '<a class="ll-wordset-card__lesson-link" aria-label="'+item.name+'" href="'+item.url+'"><div class="ll-wordset-card__preview has-images">'+preview+'</div></a>' : '';
    return '<article class="ll-wordset-card" data-cat-id="'+item.id+'"><div class="ll-wordset-card__top"><label class="ll-wordset-card__select"><input type="checkbox" data-ll-wordset-select value="'+item.id+'"></label><a class="ll-wordset-card__heading" href="'+item.url+'"><h2 class="ll-wordset-card__title">'+item.name+'</h2></a></div>'+media+progress+actions+'</article>';
  }
  if (options.sparse) {
    config.categories = config.categories.map(cat=>({...cat,preview_deferred:true,has_images:true}));
    config.lazyCards={enabled:true,nonce:'lazy',token:'cards',wordsetId:77,total:16,loaded:1};
  }
  if (options.flat && options.transcriptionReview) {
    config.curriculumLevels = {transcriptionOnly:true,levels:[],i18n:labels,
      transcriptionReviewNonce:'transcript-editor',transcriptionReviewPrimeAudio:'/orthography-prime.mp3'};
  } else if (options.flat) delete config.curriculumLevels;
  if (options.young) {
    config.youngChildHome = true;
    config.curriculumLevels.lessonsOnly = true;
  }
  if (options.middle) {
    const policy = {middleChildProfile:true, allowStars:false, allowDueReview:false, allowAdvancedQuizzes:false};
    Object.assign(config, policy);
    Object.assign(config.curriculumLevels, policy);
  }
  const flatShell = options.transcriptionReview ? '<div data-ll-wordset-levels hidden></div>' : '';
  const shell = options.flat ? flatShell : '<section data-ll-wordset-levels><div class="ll-level-grid">' +
    config.curriculumLevels.levels.map(group => '<article class="ll-level-card"><h2 class="ll-level-title">Level ' + group.level + '</h2></article>').join('') + '</div></section>';
  const selectionBar = options.selectionBar
    ? '<div class="ll-wordset-selection-bar" data-ll-wordset-selection-bar hidden><span data-ll-wordset-selection-text></span>'
      + '<button type="button" class="ll-wordset-select-all" data-ll-wordset-select-all hidden>Select all</button>'
      + '<label class="ll-wordset-selection-bar__priority-toggle ll-wordset-selection-bar__priority-toggle--new" hidden>'
      + '<input type="checkbox" data-ll-wordset-selection-new-only><span class="ll-wordset-selection-bar__priority-icon" aria-hidden="true"></span>New words only</label>'
      + '<div class="ll-wordset-selection-bar__actions">' + Object.entries(modeNames).map(([mode,name]) =>
        '<button type="button" data-ll-wordset-selection-mode data-mode="' + mode + '">' + name + '</button>').join('')
      + '</div><button type="button" data-ll-wordset-selection-clear aria-label="Clear selection">×</button></div>'
    : '';
  const progressMini = options.progressMini
    ? '<a class="ll-wordset-progress-mini ll-wordset-progress-mini--with-due" data-ll-wordset-progress-mini-root href="/progress/" aria-label="Open progress">' +
      Object.keys(config.summaryCounts).map(status => '<span class="ll-wordset-progress-pill ll-wordset-progress-pill--' + status + '">' +
        '<span class="ll-wordset-progress-pill__icon"></span><span class="ll-wordset-progress-pill__value" data-ll-progress-mini-' + status + '></span></span>').join('') +
      '<span class="ll-wordset-progress-pill ll-wordset-progress-pill--older is-loading" aria-hidden="true">' +
      '<span class="ll-wordset-progress-pill__icon"></span><span class="ll-wordset-progress-pill__value" data-ll-progress-mini-due></span></span></a>'
    : '';
  const progressHeader = progressMini && '<header class="ll-wordset-hero"><div class="ll-wordset-hero__identity"><h1 class="ll-wordset-title">Wordset</h1></div>' +
    '<div class="ll-wordset-hero__tools">' + progressMini + '</div></header>';
  const gamesControls = !options.navigationControls ? '' : options.middle
    ? '<div class="ll-wordset-young-games" data-ll-young-child-games><button type="button" data-ll-young-bubble-pop>Bubble Pop</button><a class="ll-wordset-link-chip--games" href="/games/">All games</a></div>'
    : '<div class="ll-wordset-menu-row"><a class="ll-wordset-menu__games ll-wordset-link-chip--games" href="/games/">Open games</a>' +
      '<details class="ll-wordset-menu"><summary><span class="ll-wordset-menu__title">Wordset</span><span class="ll-wordset-menu__toggle"></span></summary></details></div>';
  const generalActions = '<div class="ll-wordset-top-actions"><button type="button" data-ll-wordset-start-mode data-mode="practice">Wordset practice</button></div>';
  const childClass = options.young || options.middle ? ' ll-wordset-page--child' : '';
  const searchControl = options.middle ? '' :
    '<div class="ll-wordset-progress-search ll-wordset-progress-search--wordset-page"><input class="ll-wordset-progress-search__input" aria-label="Search" placeholder="Search words or translations" type="search" data-ll-wordset-page-search>' + searchIcon + '<button class="ll-wordset-progress-search__clear" data-ll-wordset-page-search-clear hidden aria-label="Clear search">Clear</button></div>';
  const sortControl = options.navigationControls
    ? '<div class="ll-wordset-main-sort" data-ll-wordset-main-sort-root><button type="button" data-ll-wordset-main-sort-toggle>Sort by</button></div>' : '';
  const searchTools = searchControl || sortControl
    ? '<div class="ll-wordset-grid-tools"><div class="ll-wordset-grid-search-tools">' + searchControl + sortControl + '</div></div>' : '';
  const body = () => (options.rtl ? '<html dir="rtl">' : '') + '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/core.css"><link rel="stylesheet" href="/catalog.css"><link rel="stylesheet" href="/levels.css">' +
    '<main class="ll-wordset-page' + childClass + '" data-ll-wordset-page' + (options.young ? ' data-ll-wordset-view="main" data-ll-young-lessons' : options.flat ? '' : ' data-ll-level-initial') + (options.middle ? ' data-ll-middle-child' : '') + '>' + progressHeader + gamesControls + generalActions + searchTools +
    shell + (options.games ? levelGameDialog() : '') + '<div data-ll-wordset-main-grid class="ll-wordset-grid">' + catalog.slice(0,options.sparse ? 1 : options.initialCards).map(item=>existing(item)).join('') +
    '</div><div data-ll-wordset-page-search-empty hidden>Empty</div>' + selectionBar + '</main><div id="ll-study-results-actions" style="display:none"><button id="ll-study-results-same-chunk"></button><button id="ll-study-results-different-chunk"></button><button id="ll-study-results-next-chunk"></button></div><script>window.llWordsetPageData='+JSON.stringify(config)+'</script>' +
    '<script src="/jquery.js"></script>' +
    (options.deferredQuizLoader
      ? '<div style="display:none" id="ll-tools-flashcard-popup"><div id="ll-tools-flashcard-quiz-popup"><button id="ll-tools-close-flashcard">Close</button></div></div>' +
        '<script src="/assets.js"></script><template data-ll-quiz-assets><script src="/loader.js"></script></template>'
      : '<script src="/loader.js"></script>') +
    (options.transcriptionReview ? '<script src="/transcription-review.js"></script>' : '') +
    '<script src="/levels.js"></script><script src="/main.js"></script>';
  await page.route(base+'/**', async route => {
    const url = new URL(route.request().url());
    if (url.pathname === '/ajax') {
      const params = new URLSearchParams(route.request().postData() || '');
      const data = Object.fromEntries(params);
      reqs.push(data);
      if (data.action === 'll_tools_gender_grammar_daily_answer' && options.genderGrammarAnswer) {
        await options.genderGrammarAnswer(data);
        return route.fulfill({json:{success:true,data:{recorded:true}}});
      }
      if (data.action === 'll_tools_daily_transcription_review') {
        const transcript = options.transcriptionReview(data);
        return route.fulfill(transcript.status ? transcript : {json:{success:true,data:transcript}});
      }
      if (data.operation === 'completion_seen') {
        const history={},celebrate=[];
        for(const [key,value] of Object.entries(data)){
          const level=key.match(/^levels\[(\d+)\]$/)?.[1];
          if(!level) continue;
          const previous=options.completionHistory[level];
          if(previous===0 && value==='1') celebrate.push(Number(level));
          history[level]=options.completionHistory[level]=Math.max(previous || 0,Number(value));
        }
        return route.fulfill({json:{success:true,data:{history,celebrate}}});
      }
      if(data.action === 'll_tools_wordset_page_lazy_cards' && (data.category_ids || data.content_ids)) {
        if (options.pauseThumbnails) await options.pauseThumbnails;
        if (options.holdPreview && data.category_ids?.split(',').includes(options.holdPreview.id)) await options.holdPreview.until;
        if (options.thumbnailLookupFails) return route.fulfill({status:500,body:''});
        const ids=data.category_ids?.split(',').map(Number) || [];
        const videos=data.content_ids?.split(',').map(Number) || [];
        if (videos.length) await options.holdVideo;
        const html=ids.map(id=>{
          const urls=options.serverPreviews?.[id] || ['/thumbnail.svg','/thumbnail-two.svg'];
          const card=existing(catalog.find(cat=>cat.id===id),
            urls.map(src=>'<span class="ll-wordset-preview-item ll-wordset-preview-item--image"><img src="'+src+'" alt=""></span>').join(''));
          return options.lazyBadge ? card.replace('</h2>', '</h2>'+options.lazyBadge) : card;
        }).join('') + videos.map(id=>'<article class="ll-wordset-card" data-ll-wordset-card-type="content" data-lesson-id="'+id+'"><a class="ll-wordset-card__heading" href="/video/'+id+'">Video</a></article>').join('');
        return route.fulfill({json:{success:true,data:{category_ids:ids,content_ids:videos,html}}});
      }
      if (data.operation === 'summary') {
        if (data.levels_only === '1' && options.savedLevelPreview) {
          return route.fulfill({json:{success:true,data:{levels_only:true,...options.savedLevelPreview}}});
        }
        if (options.holdSummary) await options.holdSummary;
        if (options.pauseSummary) await options.pauseSummary;
        const attempt = reqs.filter(request=>request.operation==='summary').length;
        const response = await options.summaryResponses?.[attempt - 1];
        if (response) return route.fulfill(response);
        if (options.prepare && reqs.filter(r => r.operation === 'summary').length === 1) {
          return route.fulfill({status:503,json:{success:false,data:{code:'ll_level_progress_preparing',retry_after:1}}});
        }
        const first=options.completed ? {...summaryRow,mastered:10,working:0,new:0,next_category_id:0} : summaryRow;
        if (options.overlap) first.practice_activity={category_ids:[1,2],word_count:2,word_count_label:'2 words',focus:'working',label:'1 word in progress'};
        const second = {...summaryRow,days:30,due:0,practice_category_id:0,next_category_id:options.exerciseOnly ? 0 : 15};
        if (options.partialSummary) {
          if (!data.ready_levels) {
            return route.fulfill({json:{success:true,data:{preparing:true,ready_lessons:14,ready_levels:[1],levels:{1:first}}}});
          }
          await options.partialSummary;
        }
        if (options.secondSummaryModes) second.modes=options.secondSummaryModes;
        const totals=options.summary || {due:2,review:dailyReview(goal('due',2)),levels:{1:first,2:second}};
        return route.fulfill({json:{success:true,data:totals}});
      }
      if (data.operation === 'interval') {
        summaryRow.days=Number(data.days);
        return route.fulfill({json:{success:true,data:{level:1,days:summaryRow.days}}});
      }
      if (data.operation === 'launch' && options.launchResponses) {
        const attempt=reqs.filter(req=>req.operation==='launch').length;
        const response=options.launchResponses[attempt-1];
        if (response) return route.fulfill(response);
      }
      if (data.operation === 'launch' && options.launchFailure) return route.fulfill(options.launchFailure);
      if (data.operation === 'launch' && data.goal_reason === 'gender' && options.genderGrammar) {
        return route.fulfill({json:{success:true,data:{mode:'gender',reason:'gender',gender_grammar:options.genderGrammar}}});
      }
      if ((data.operation === 'launch' || data.operation === 'quiz') && options.successful) {
        if (data.launch_mode === 'listening' && options.coldListening) {
          return route.fulfill({json:{success:true,data:{mode:'listening',stream_categories:true,category_ids:[2,1],session_word_ids:[]}}});
        }
        if (data.operation==='quiz' && options.quizWarming && data.launch_mode==='practice') {
          const attempt=reqs.filter(req=>req.operation==='quiz' && req.launch_mode==='practice').length;
          if(attempt<=2) return route.fulfill({status:attempt===1?429:503,headers:{'Retry-After':'1'},
            json:{success:false,data:{code:attempt===1?'cache_warming':'ll_level_progress_preparing'}}});
        }
        if (data.launch_mode === 'learn' && !options.exactLearn) return route.fulfill({json:{success:true,data:{mode:'learning',category_ids:[15],session_word_ids:[]}}});
        const mode=data.launch_mode==='learn' || data.goal_reason==='learn' ? 'learning'
          : data.goal_reason==='self_check' ? 'self-check' : data.operation==='quiz' ? data.launch_mode : 'practice';
        const continuation = options.continuationPlans && data.finished_word_ids
          ? await options.continuationPlans[data.finished_word_ids] : options.plan;
        if (options.continuationPlans && data.finished_word_ids && !continuation) {
          return route.fulfill({status:409,json:{success:false,data:{code:'ll_level_no_activity'}}});
        }
        const plan = continuation || (options.overlap && data.level === '1'
          ? {category_ids:[1,2],session_word_ids:[2002,1001],word_category_ids:{2002:2,1001:1}}
          : {category_ids:[2],session_word_ids:[2002],word_category_ids:{2002:2}});
        const chunks=[];
        for(let start=0;start<plan.session_word_ids.length;start+=12) {
          const word_ids=plan.session_word_ids.slice(start,start+12);
          const category_ids=[...new Set(word_ids.map(id=>plan.word_category_ids[id]))];
          const chunk={word_ids,category_ids};
          if(data.launch_mode==='gender') chunk.details={gender_level:2,gender_auto_continue:true};
          if(mode==='learning') Object.assign(chunk,{target_word_ids:word_ids,compatibility_key:'no-image|audio->image'});
          chunks.push(chunk);
        }
        const bounded=(!data.finished_word_ids && options.bounded) || {...chunks[0],mode,chunks,chunk_count:chunks.length,matched_count:plan.session_word_ids.length,planned_count:plan.session_word_ids.length,truncated:false,
          ...(mode==='learning'?{expanded_count:0}:{})};
        const reason=data.goal_reason ? {reason:data.goal_reason} : {};
        return route.fulfill({json:{success:true,data:{mode,...reason,...plan,bounded}}});
      }
      if (data.action === 'll_user_study_selection_launch_plan' && options.selectionPlan) {
        data.requestedCategoryIds=params.getAll('category_ids[]').map(Number);
        return route.fulfill({json:{success:true,data:{plan:options.selectionPlan}}});
      }
      if (data.action === 'll_get_words_by_category' || data.action === 'll_get_flashcard_payload_page') {
        if (options.holdCandidate && data.candidate_word_ids?.split(',')[0] === options.holdCandidate.id) {
          await options.holdCandidate.until;
        }
        let wordIds=(options.plan || options.selectionPlan) && data.candidate_word_ids ? data.candidate_word_ids.split(',').map(Number) :
          data.category_id === '15' ? [1501,1502,1503,1504,1505,1506] : [1001,2002,9999];
        if (options.selectionPlan && data.candidate_word_ids) {
          wordIds=wordIds.filter(id=>Math.floor(id/100)===Number(data.category_id));
        }
        const rows=wordIds.map(id=>({id,title:'Word '+id,label:'Word '+id,translation:'Translation '+id,audio:'/sound.mp3',image:'/thumbnail.svg',
          grammatical_gender:id%2===0?'Masculine':'Feminine',part_of_speech:['noun']}));
        if (options.untracked) rows.splice(0,rows.length,{id:78493,is_prompt_card:true,answer_word_id:2002,progress_word_id:0});
        const payload=data.action === 'll_get_flashcard_payload_page' ? {rows,next_cursor:''} : rows;
        return route.fulfill({json:{success:true,data:payload}});
      }
      if (data.operation === 'launch') return route.fulfill({status:409,json:{success:false,data:{code:'ll_level_no_activity'}}});
      return route.fulfill({json:{success:true,data:{}}});
    }
    if (url.pathname.startsWith('/thumbnail')) {
      if (options.pauseImages) await options.pauseImages;
      if (url.pathname === '/thumbnail-broken') return route.fulfill({status:404,body:''});
      return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><circle cx="20" cy="20" r="17" fill="teal"/></svg>'});
    }
    if (url.pathname === '/jquery.js' && options.scriptGate) await options.scriptGate;
    if (url.pathname === '/loader.js' && options.deferredQuizLoader) await options.deferredQuizLoader;
    if (files[url.pathname]) return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:files[url.pathname]});
    if (options.badgeCookie && options.signed) {
      // WebKit can omit the Cookie header from intercepted navigation requests.
      const cookies=await page.context().cookies(url.href);
      config.curriculumLevels.badgeLayout={cookie:options.badgeCookie,slots:cookies.find(item=>item.name===options.badgeCookie)?.value || '',
        rows:cookies.find(item=>item.name===options.badgeCookie + '_rows')?.value || ''};
      config.curriculumLevels.dailyGoalDay = options.receiptDay || day;
      config.curriculumLevels.dailyGoalLayout = dailyLayoutFromCookie(
        cookies.find(item => item.name === options.badgeCookie + '_daily'), config.curriculumLevels.dailyGoalDay, options.receiptResetIn);
    }
    if (options.completedLevels) config.curriculumLevels.completedLevels=options.completedLevels;
    return route.fulfill({contentType:'text/html',body:url.pathname === '/' ? body() : '<h1>Lesson</h1>'});
  });
  await page.goto(base+'/'+(options.hash || ''), {waitUntil: options.scriptGate ? 'commit' : 'load'});
  if (!options.scriptGate && !options.noScripts && !options.flat) {
    await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view',options.young ? 'lessons' : options.initialView || 'home');
  }
  return reqs;
}

test('a lesson game joins Learn and Practice and retires after launch until the next study', async ({page}) => {
  await page.setViewportSize({width:320,height:780});
  const activity = {id:'map-labels', category_id:2, label:'Label the map',
    url:'/?ll_lesson_activity=map-labels&ll_activity_lesson=123', icon:'map'};
  const row = {total:10, mastered:2, studied:8, working:6, new:2, hard:1, starred:0, due:0, days:30,
    next_category_id:1, practice_category_id:2, last_studied_at:'2027-01-02 10:00:00', lesson_activity:activity};
  const options = {signed:true,badgeCookie:'ll_level_activity_a',lessonActivityIcons:{map:'<svg class="map-icon"></svg>'},summary:{levels:{
    1:row, 2:{...row,next_category_id:15,practice_category_id:0}
  },review:dailyReview(goal('learn',2))}};
  const requests = await mount(page,options);
  await page.addScriptTag({path:path.join(root,'js/lesson-activity-links.js')});
  let release;
  const opening = new Promise(resolve=>{release=resolve;});
  await page.route(base+activity.url,async route=>{
    await opening;
    await route.fulfill({contentType:'text/html',body:'<h1>Game</h1>'});
  });
  const card = page.locator('[data-ll-level-card="1"]');
  const launch = card.getByRole('link',{name:'Play Label the map · Lesson 2',exact:true});
  await expect(launch).toBeVisible();
  await expect(launch.locator('.map-icon')).toBeVisible();
  await expect(launch).toHaveAttribute('href',base+activity.url);
  await expect(card.locator('[data-ll-level-action="learn"]')).toBeVisible();
  await expect(card.locator('[data-ll-level-action="practice"]')).toBeVisible();
  await expect(page.locator('[data-ll-level-card="2"] [data-ll-lesson-activity]')).toHaveCount(0);
  expect(await card.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
  await expect.poll(async()=>(await page.context().cookies(base)).find(item=>item.name===options.badgeCookie+'_rows')?.value).toBe('62');
  // Locator actions wait for the new document, so capture the link's outgoing frame.
  let frame;
  await page.exposeFunction('recordLessonOpening',value=>{frame=value;});
  await launch.evaluate(link=>window.addEventListener('click',()=>requestAnimationFrame(()=>{
    const spinner = getComputedStyle(link.querySelector('.ll-level-mode-icon'));
    window.recordLessonOpening({busy:link.getAttribute('aria-busy'),spinner:spinner.borderTopColor});
  }),{once:true}));
  try {
    await launch.focus();
    await page.keyboard.press('Enter');
    await expect.poll(()=>frame,{timeout:3000}).toEqual({busy:'true',spinner:'rgba(0, 0, 0, 0)'});
  } finally { release(); }
  await expect(page).toHaveURL(base+activity.url);
  expect(requests.filter(r=>['launch','level_game','quiz'].includes(r.operation))).toEqual([]);
  await page.goBack();
  await expect(card.locator('[data-ll-level-action="practice"]')).toBeVisible();
  await expect(launch).toHaveCount(0);
  options.badgeCookie='ll_level_activity_b';
  await page.reload();
  await expect(launch).toBeVisible();
  options.badgeCookie='ll_level_activity_a';
  row.last_studied_at='2027-01-02 11:00:00';
  await page.reload();
  await expect(launch).toBeVisible();
  activity.url='https://other.test/map';
  await page.reload();
  await expect(card.locator('[data-ll-level-action="practice"]')).toBeVisible();
  await expect(launch).toHaveCount(0);
});

const mapActivity = {id:'map-labels', placement:'level-card', title:'Quiz 55.5', icon:'map', label:'Label the map',
  url:'/?ll_lesson_activity=map-labels&ll_activity_lesson=123', image:base+'/thumbnail-map.svg'};
test('the illustrated level game follows the lazy video once, outside selection, sorting and search', async ({page})=>{
  await page.setViewportSize({width:390,height:844});
  const catalog = categories.map(cat=>cat.id <= 4 ? {...cat,name:'Quiz 55.'+cat.id,lesson_activities:[mapActivity]} : cat);
  const groups = [{level:55,categoryIds:[1,2,3,4],contentIds:[501],nextId:1,practiceId:2},
    {level:56,categoryIds:[15],contentIds:[],nextId:15}];
  let release;
  const holdVideo = new Promise(resolve=>{release=resolve;});
  const options = {categories:catalog,groups,sparse:true,sort:'alpha-desc',holdVideo,selectionBar:true,
    lessonActivityIcons:{map:'<svg></svg>'},signed:true,summary:{levels:{55:{total:40,learn_word_count:10,
      next_category_id:1,practice_category_id:2,last_studied_at:'2027-01-02 10:00:00',lesson_activity:{...mapActivity,category_id:1}}},
      review:dailyReview(goal('learn',2))}};
  const requests = await mount(page, options);
  const grid=page.locator('[data-ll-wordset-main-grid]');
  const game=grid.locator('.ll-lesson-game-card[data-ll-level-game="map-labels"]');
  await expect(page.getByRole('link',{name:'Play Label the map · Quiz 55.5'})).toBeVisible();
  await expect(game).toHaveCount(0);
  try {
    await page.getByRole('button',{name:'Browse lessons · Level 55'}).click();
    await expect.poll(()=>requests.some(req=>req.content_ids==='501')).toBe(true);
    await expect(game).toHaveCount(1);
  } finally { release(); }
  await expect(grid.locator('[data-lesson-id="501"]')).toBeVisible();
  await expect(grid.locator('article:visible')).toHaveCount(6);
  await expect(grid.locator('article[data-cat-id]:visible').first()).toHaveAttribute('data-cat-id','4');
  await expect(grid.locator('article:visible').last()).toHaveAttribute('data-ll-level-game','map-labels');
  await expect(game).toContainText('Quiz 55.5');
  await expect(game).toContainText('Label the map');
  await expect(game.locator('img')).toHaveAttribute('src',mapActivity.image);
  await expect(game.getByRole('link',{name:'Quiz 55.5 · Play Label the map'}))
    .toHaveAttribute('href',base+mapActivity.url+'&ll_activity_level=55');
  await expect(grid.locator('[data-cat-id] [data-ll-lesson-activity="map-labels"]')).toHaveCount(0);
  await expect(game.locator('input,[data-ll-wordset-category-mode]')).toHaveCount(0);
  await grid.locator('[data-cat-id="1"] input').press('Space');
  await page.getByRole('button',{name:'Select all',exact:true}).click();
  await expect(grid.locator('input:checked')).toHaveCount(4);
  await expect(page.locator('[data-ll-wordset-selection-text]')).toHaveText('40 words');
  await page.getByRole('searchbox').fill('Quiz 55.1');
  await expect(game).toHaveCount(0);
  await page.getByRole('button',{name:'Clear search'}).click();
  await expect(game).toHaveCount(1);
  await expect(grid.locator('article:visible').last()).toHaveAttribute('data-ll-level-game','map-labels');
  await page.getByRole('button',{name:'Back',exact:true}).click();
  await expect(game).toHaveCount(0);
  await page.getByRole('button',{name:'Browse lessons · Level 56'}).click();
  await expect(grid.locator('article:visible')).toHaveCount(1);
  await expect(game).toHaveCount(0);
});

test('a direct level link is consumed once and keeps the extra game after all pages of lessons',async({page})=>{
  await page.setViewportSize({width:390,height:664});
  const numberedMap={...mapActivity,quiz_url:base+'/biblical-hebrew/quiz-55-5/',quiz_level:55};
  const catalog=categories.map(cat=>cat.id===1 ? {...cat,lesson_activities:[numberedMap]} : cat);
  await mount(page,{hash:'#ll-level-55',initialView:'level',categories:catalog,sparse:true,
    groups:[{...groups[0],level:55}],lessonActivityIcons:{map:'<svg></svg>'}});
  await page.addStyleTag({content:'.ll-wordset-card {min-height:150px!important;}'});
  await expect(page).toHaveURL(base+'/');
  await expect(page.locator('[data-ll-wordset-levels] .ll-level-title')).toHaveText('Level 55');
  const grid=page.locator('[data-ll-wordset-main-grid]');
  const game=grid.locator('[data-ll-level-game]');
  await expect(grid.locator('article:visible')).toHaveCount(12);
  await expect(game).toHaveCount(0);
  await page.getByRole('button',{name:'Show more lessons'}).press('Enter');
  await expect(grid.locator('[data-cat-id="13"] :focus')).toHaveCount(1);
  await expect(grid.locator('article:visible')).toHaveCount(15);
  await expect(game).toHaveCount(1);
  await expect(game.locator('a')).toHaveAttribute('href',numberedMap.quiz_url);
  await page.reload();
  await expect(grid.locator('article:visible').last()).toHaveAttribute('data-ll-level-game','map-labels');
  await page.getByRole('button',{name:'Back',exact:true}).click();
  await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','home');
  await expect(game).toHaveCount(0);
});

test('unavailable level hashes stay on the overview and inactive assignments cannot add a game',async({page})=>{
  const blocked=[{is_public:false},{hidden:true},{is_virtual_category:true},{deletion_status:'running'}];
  const catalog=categories.map(cat=>cat.id<=blocked.length ? {...cat,...blocked[cat.id-1],lesson_activities:[mapActivity]} : cat);
  await mount(page,{hash:'#ll-level-999',categories:catalog,groups:[{...groups[0],categoryIds:[1,2,3,4,5],level:55}],
    lessonActivityIcons:{map:'<svg></svg>'}});
  await expect(page).toHaveURL(base+'/#ll-level-999');
  await page.getByRole('button',{name:'Browse lessons · Level 55'}).click();
  await expect(page.locator('article[data-cat-id="5"]')).toBeVisible();
  await expect(page.locator('[data-ll-level-game]')).toHaveCount(0);
});

test('young home keeps lesson stars and quiz buttons without daily goals or wordset progress', async ({page}) => {
  await page.setViewportSize({width:320, height:700});
  const requests = await mount(page, {young:true,signed:true,initialCards:2,previewActions:['learning','practice','listening'],
    modeUi:{listening:{svg:listeningIcon}}, summary:{levels:{}, review:dailyReview(goal('learn', 2))}});
  const grid = page.locator('[data-ll-wordset-main-grid]');
  await expect(grid).toBeVisible();
  const lessonButton = grid.locator('[data-ll-wordset-category-mode]').first();
  await expect(lessonButton).toBeVisible();
  await expect(lessonButton).toHaveCSS('width', '56px');
  await expect(lessonButton).toHaveCSS('height', '56px');
  await expect(page.locator('[data-ll-wordset-page]')).toHaveCSS('background-color', 'rgb(247, 227, 163)');
  for (const [mode, tint] of [['learning', '--ll-wp-pill-slate'], ['practice', '--ll-wp-pill-blue'], ['listening', '--ll-study-listen-tint']]) {
    const button = grid.locator('[data-ll-wordset-category-mode][data-mode="' + mode + '"]').first();
    await expect(button).toBeVisible();
    await expect(button).toHaveCSS('background-color', await paletteColor(button, tint));
  }
  const headphones = grid.locator('[data-ll-wordset-category-mode][data-mode="listening"]').first().locator('svg path');
  await expect(headphones.nth(0)).toHaveCSS('fill', 'rgb(154, 52, 18)');
  await expect(headphones.nth(1)).toHaveCSS('fill', 'rgb(154, 52, 18)');
  await expect(headphones.nth(2)).toHaveCSS('fill', 'rgb(243, 160, 85)');
  const stars = grid.getByRole('meter', {name:'Progress'}).first();
  await expect(stars).toBeVisible();
  await expect(stars.locator('.ll-wordset-card__progress-star')).toHaveCount(5);
  await expect(page.locator('[data-ll-level-card], .ll-level-card')).toHaveCount(0);
  await page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
  await expect.poll(() => requests.filter(r => r.operation === 'summary').length).toBeGreaterThan(1);
  await expect(dailyBoard(page)).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-mini-root]')).toHaveCount(0);
  await expect(grid).toBeVisible();
  await expect(stars).toBeVisible();
});

test('slow quiz scripts paint curriculum rows before initialization and leave flat catalogs visible', async ({page}) => {
  for (const flat of [false, true]) {
    let release;
    const scriptGate = new Promise(resolve => { release = resolve; });
    try {
      await mount(page, {flat, signed:true, scriptGate});
      const grid = page.locator('[data-ll-wordset-main-grid]');
      await expect(page.getByRole('searchbox')).toBeVisible();
      if (flat) {
        await expect(grid.getByRole('link').first()).toBeVisible();
      } else {
        await expect(page.getByRole('heading', {name:'Level 1', exact:true})).toBeVisible();
        await expect(grid).toBeHidden();
        await expect(page.locator('[data-ll-wordset-levels] button')).toHaveCount(0);
        const row = await page.locator('.ll-level-card').first().boundingBox();
        const search = await page.locator('.ll-wordset-progress-search--wordset-page').boundingBox();
        expect(Math.abs(row.x - search.x)).toBeLessThanOrEqual(1);
        expect(Math.abs(row.width - search.width)).toBeLessThanOrEqual(1);
      }
    } finally { release(); }
    await page.waitForLoadState('load');
    if (!flat) await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','home');
    await page.unrouteAll({behavior:'wait'});
  }
});

test('without JavaScript both curriculum and flat wordsets expose regular lesson links', async ({browser}) => {
  const context = await browser.newContext({javaScriptEnabled:false});
  try {
    for (const flat of [false, true]) {
      const page = await context.newPage();
      await mount(page, {flat, noScripts:true});
      await expect(page.locator('[data-ll-wordset-levels]')).toBeHidden();
      const lesson = page.getByRole('link', {name:'Lesson 1', exact:true});
      await expect(lesson).toBeVisible();
      await lesson.click();
      await expect(page.getByRole('heading', {name:'Lesson', exact:true})).toBeVisible();
      await page.close();
    }
  } finally { await context.close(); }
});

test('mobile browse, bounded pages, global search, clear, and Back preserve their own scope', async ({page}) => {
  await page.setViewportSize({width:390,height:664});
  const errors=[];
  page.on('pageerror', e=>errors.push(e.message));
  const requests=await mount(page,{selectionBar:true,previewActions:true});
  await page.addStyleTag({content:`
    .ll-wordset-card { min-height: 150px !important; }
    input[type="search"] { background: #fafafa; }
  `});
  const grid=page.locator('[data-ll-wordset-main-grid]');
  const search=page.getByRole('searchbox');
  const home=page.locator('[data-ll-wordset-page]');
  const glass=page.locator('.ll-wordset-progress-search__icon');
  await expect(search).toHaveCSS('background-color','rgb(255, 255, 255)');
  await expect(glass).toBeVisible();
  await expect(glass).toHaveAttribute('aria-hidden','true');
  const inputBox=await search.boundingBox();
  const iconBox=await glass.boundingBox();
  const startPadding=await search.evaluate(el=>parseFloat(getComputedStyle(el).paddingInlineStart));
  expect(iconBox.x).toBeGreaterThan(inputBox.x);
  expect(iconBox.x+iconBox.width).toBeLessThan(inputBox.x+startPadding);
  await expect(glass).toHaveCSS('pointer-events','none');
  await expect(grid).toBeHidden();
  const overview=page.locator('.ll-level-grid');
  const overviewBox=await overview.boundingBox();
  const initialHistoryLength=await page.evaluate(()=>history.length);
  const generalActions=page.getByRole('button',{name:'Wordset practice',exact:true});
  await search.click();
  await search.press('Space');
  await expect(home).toHaveAttribute('data-ll-level-view','home');
  await expect(grid).toBeHidden();
  await expect(generalActions).toBeHidden();
  expect(await page.evaluate(()=>history.length)).toBe(initialHistoryLength);
  expect(await overview.boundingBox()).toEqual(overviewBox);
  await expect(page.locator('[aria-current="step"],.ll-level-card.is-current')).toHaveCount(0);
  const guestLearn=overview.locator('[data-ll-level-card="1"]').getByRole('button',{name:'Learn · 10 words',exact:true});
  await expect(guestLearn).toHaveCSS('background-color',await paletteColor(guestLearn,'--ll-wp-pill-slate'));
  await expect(guestLearn).toHaveCSS('border-top-color',await paletteColor(guestLearn,'--ll-wp-pill-slate-border'));
  await expect(guestLearn.locator('.ll-level-action-name')).toHaveText('10 words');
  await expect(guestLearn.locator('.ll-level-action-focus')).toHaveCount(0);
  await expect(guestLearn.locator('.ll-level-activity-mode:first-child .ll-level-mode-icon')).toBeVisible();
  await expect(guestLearn.locator('.ll-level-mode-caption')).toHaveText('Learn');
  await expect(guestLearn.locator('.ll-level-thumbs')).toHaveCount(0);
  await expect(guestLearn.locator(':scope > .ll-level-glyph--forward:last-child')).toBeVisible();
  await page.getByRole('button',{name:'Browse lessons · Level 1'}).focus();
  await page.keyboard.press('Enter');
  await expect(grid.locator('article:visible')).toHaveCount(12);
  await page.getByRole('button',{name:'Show more lessons'}).scrollIntoViewIfNeeded();
  await expect(grid.locator('article:visible')).toHaveCount(14);
  await grid.locator('[data-cat-id="1"] input').press('Space');
  await page.locator('[data-ll-wordset-selection-bar]').getByRole('button',{name:'Select all',exact:true}).click();
  await expect(grid.locator('article:visible input:checked')).toHaveCount(14);
  await expect(grid.locator('[data-cat-id="15"] input')).not.toBeChecked();
  await search.focus();
  await expect(home).toHaveAttribute('data-ll-level-view','level');
  await expect(grid.locator('article:visible')).toHaveCount(14);
  await expect(grid.locator('article:visible input:checked')).toHaveCount(14);
  await search.fill('Lesson 16');
  await expect(home).toHaveAttribute('data-ll-level-view','search');
  await expect(generalActions).toBeHidden();
  await expect(grid.locator('article:visible')).toHaveCount(1);
  await expect(grid.locator('article:visible')).toContainText('Lesson 16');
  await expect(grid.locator('[data-cat-id="16"] [data-ll-level-badge]')).toHaveCount(0);
  await search.fill('Everyday');
  await expect(grid.locator('article:visible')).toHaveCount(1);
  await expect(grid.locator('article:visible [data-ll-level-badge]')).toHaveText('Level 2');
  await expect(grid.getByRole('button',{name:'Listen: Everyday Expressions'})).toBeVisible();
  await grid.locator('article:visible a').click();
  await expect(page).toHaveURL(/\/lesson\/15$/);
  await page.goBack();
  await expect(search).toHaveValue('Everyday');
  await expect(grid.locator('article:visible')).toHaveCount(1);
  await page.getByRole('button',{name:'Clear search'}).click();
  await expect(search).toHaveValue('');
  await expect(search).toBeFocused();
  await expect(home).toHaveAttribute('data-ll-level-view','level');
  await expect(grid.locator('article:visible')).toHaveCount(14);
  await search.fill('Everyday');
  await expect(home).toHaveAttribute('data-ll-level-view','search');
  await page.getByRole('button',{name:'Back'}).click();
  await expect(home).toHaveAttribute('data-ll-level-view','level');
  await expect(grid.locator('article:visible')).toHaveCount(14);
  await page.getByRole('button',{name:'Back'}).click();
  await expect(grid).toBeHidden();
  await expect(page.getByRole('button',{name:/Additional lessons/})).toHaveCount(0);
  await expect(page.locator('[data-ll-level-card]')).toHaveCount(2);
  expect(requests.filter(r=>r.operation)).toEqual([]);
  expect(errors).toEqual([]);
});

test('active flat wordset search hides general launch actions and keeps lesson actions available',async({page})=>{
  await mount(page,{flat:true,previewActions:['learning','practice','listening']});
  const search=page.getByRole('searchbox');
  const generalAction=page.getByRole('button',{name:'Wordset practice',exact:true});
  const result=page.locator('.ll-wordset-card[data-cat-id="15"]');
  await search.click();
  await expect(generalAction).toBeVisible();
  await search.fill('Everyday');
  await expect(generalAction).toBeHidden();
  await expect(page.locator('.ll-wordset-card:visible')).toHaveCount(1);
  await expect(result.getByRole('button',{name:'Listen: Everyday Expressions'})).toBeVisible();
  for (const [name, tint] of [['Learn', '--ll-wp-pill-slate'], ['Practice', '--ll-wp-card'], ['Listen', '--ll-wp-card']]) {
    const button = result.getByRole('button',{name:name + ': Everyday Expressions'});
    await expect(button).toHaveCSS('background-color', await paletteColor(button, tint));
  }
  await page.getByRole('button',{name:'Clear search'}).click();
  await expect(generalAction).toBeVisible();
  await expect(page.locator('.ll-wordset-card:visible')).toHaveCount(categories.length);
});

test('a short grid loads the next page on continued scrolling without draining the level while stationary',async({page})=>{
  await page.setViewportSize({width:1200,height:980});
  const catalog=Array.from({length:60},(_,i)=>({...categories[0],id:i+1,name:'Lesson '+(i+1),url:'/lesson/'+(i+1)}));
  await mount(page,{categories:catalog,groups:[{level:1,categoryIds:catalog.map(cat=>cat.id),contentIds:[],nextId:1,practiceId:1}]});
  await page.addStyleTag({content:`
    .ll-wordset-page .ll-wordset-grid{display:grid;grid-template-columns:repeat(6,1fr)}
    .ll-wordset-page .ll-wordset-card{height:48px;min-height:0;overflow:hidden;padding:0}
    .ll-wordset-page:after{content:"";display:block;height:1300px}`});
  await page.getByRole('button',{name:'Browse lessons · Level 1'}).click();
  const cards=page.locator('[data-ll-wordset-main-grid] article:visible');
  await expect(cards).toHaveCount(24);
  await page.evaluate(()=>window.dispatchEvent(new Event('scroll')));
  await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
  await expect(cards).toHaveCount(24);
  await page.evaluate(()=>window.scrollTo(0,50));
  await expect(cards).toHaveCount(36);
  await page.evaluate(()=>window.scrollTo(0,100));
  await expect(cards).toHaveCount(48);
});

test('personalized cards retry preparing summaries, expose review scopes, and autosave intervals', async ({page})=>{
  const messages=[];
  page.on('pageerror', e=>messages.push(e.message));
  const reqs=await mount(page,{signed:true,prepare:true,catalogNonce:true});
  await expect(page.getByText('Loading progress…')).toBeVisible();
  await expect(dailyTile(page)).toBeVisible();
  const first=page.locator('[data-ll-level-card="1"]');
  await expect(first.getByLabel('3 Learned, 2 In progress, 5 New',{exact:true})).toBeVisible();
  await expect(first.getByRole('img',{name:/Added since/})).toHaveCount(0);
  const localDue=first.locator('.ll-level-card-head').getByRole('button',{name:'Due for review (2) · Level 1'});
  await expect(localDue).toBeVisible();
  await expect(first).not.toContainText(/\b3\s*\/\s*10\s*learned\b/i);
  await expect(first.locator('[data-ll-level-action="learn"]')).toBeVisible();
  await expect(page.locator('.ll-level-nudge,.is-suggested,.is-current')).toHaveCount(0);
  await expectDailyCount(dailyTile(page),0,2);
  await expect(dailyTile(page).locator('.ll-level-thumbs')).toHaveCount(0);
  await first.getByLabel('Level details · Level 1',{exact:true}).click();
  const days=first.getByRole('spinbutton',{name:labels.interval, exact:true});
  await expect(days).toHaveValue('30');
  await expect(days).toHaveAccessibleDescription(labels.days+' '+labels.intervalHelp);
  await expect(first.getByText(labels.days,{exact:true})).toBeVisible();
  await days.fill('45');
  await days.press('Tab');
  await expect(first.getByRole('status')).toHaveText('Saved');
  await expect(days).toHaveValue('45');
  await expect.poll(()=>reqs.filter(r=>r.operation==='summary').length).toBeGreaterThan(2);
  await expect(page.locator('.ll-level-nudge')).toHaveCount(0);
  await dailyTile(page).click();
  await localDue.click();
  await expect(localDue).toHaveAttribute('aria-expanded','true');
  await first.locator('.ll-level-overview').getByRole('button',{name:'Practice · Due for review · Level 1'}).click();
  await first.locator('[data-ll-level-action="practice"]').click();
  await expect.poll(()=>reqs.filter(r=>r.operation==='launch').map(r=>[r.level,r.launch_mode])).toEqual([['0','review'],['1','due'],['1','practice']]);
  await expect(page.getByText('Could not start this activity.')).toBeVisible();
  expect(reqs.filter(r=>r.operation==='interval').map(r=>[r.level,r.days])).toEqual([['1','45']]);
  expect(reqs.filter(r=>r.action==='ll_user_study_recommendation')).toHaveLength(0);
  expect(messages).toEqual([]);
});

test('lazy lesson badges keep the page language when AJAX renders in another locale', async ({page}) => {
  await page.setViewportSize({width:390,height:664});
  await mount(page, {
    sparse:true, levelLabels:{level:'Nivel %d'}, groups:[{...groups[1],level:54}],
    lazyBadge:'<span class="ll-wordset-level-badge" data-ll-level-badge="54">Level 54</span>'
  });
  await page.getByRole('button',{name:'Browse lessons · Nivel 54'}).click();
  await expect(page.locator('[data-ll-wordset-levels] .ll-level-title')).toHaveText('Nivel 54');
  const lesson=page.locator('[data-ll-wordset-main-grid] article[data-cat-id="15"]');
  await expect(lesson.locator('.ll-wordset-card__preview img')).toHaveCount(2);
  await expect(lesson.locator('[data-ll-level-badge="54"]')).toHaveText('Nivel 54');
  await expect(lesson.locator('.ll-wordset-card__title')).toHaveText('Everyday Expressions');
});

test('keyboard pagination focuses the newly visible lessons and a scoped sparse browse hydrates only matching IDs',async({page})=>{
  await page.setViewportSize({width:390,height:664});
  const reqs=await mount(page,{sparse:true});
  await page.addStyleTag({content:'.ll-wordset-card {min-height:150px!important;}'});
  await expect(page.locator('[data-ll-level-card="2"] .ll-level-activity img')).toHaveCount(2);
  reqs.length=0;
  await page.getByRole('button',{name:'Browse lessons · Level 1'}).click();
  const grid=page.locator('[data-ll-wordset-main-grid]');
  await expect(grid.locator('article:visible')).toHaveCount(12);
  const more=page.getByRole('button',{name:'Show more lessons'});
  await more.focus();
  await page.keyboard.press('Enter');
  await expect(grid.locator('article:visible')).toHaveCount(14);
  await expect(grid.locator('[data-cat-id="13"] :focus')).toHaveCount(1);
  await expect(more).toBeHidden();
  const hydration=reqs.filter(r=>r.action==='ll_tools_wordset_page_lazy_cards');
  expect(hydration.length).toBeGreaterThan(0);
  expect(hydration.every(r=>r.category_ids && r.category_ids.split(',').every(id=>Number(id)<=14))).toBe(true);
});

test('returning learner sees completed levels and receives only visible CTA thumbnails',async({page})=>{
  const reqs=await mount(page,{signed:true,sparse:true,completed:true});
  await expect(page.locator('[aria-current="step"],.ll-level-card.is-current')).toHaveCount(0);
  await expect(page.locator('.ll-level-complete-trigger').filter({visible:true})).toBeVisible();
  await expect(page.locator('[data-ll-level-card="2"] .ll-level-activity img:visible')).toHaveCount(2);
  const lookups=reqs.filter(r=>r.action==='ll_tools_wordset_page_lazy_cards');
  expect(lookups.length).toBeGreaterThan(0);
  expect(lookups.every(r=>r.category_ids && r.category_ids.split(',').length<=8 && r.preview_limit==='2')).toBe(true);
});

test('the completed level check explains completion without shifting the card and stays open on refresh',async({page})=>{
  await page.setViewportSize({width:390,height:850});
  const stats={total:10,mastered:10,new:0,practice_category_id:1,days:30};
  await mount(page,{signed:true,summary:{levels:{1:stats}}});
  const card=page.locator('[data-ll-level-card="1"].is-complete');
  const trigger=card.locator('.ll-level-complete-trigger');
  const help=card.locator('.ll-level-complete-help');
  const activity=card.locator('.ll-level-activity');
  await expect(trigger).toHaveAccessibleName('Level mastered');
  await expect(help).toBeHidden();
  const height=(await card.boundingBox()).height;
  const activityTop=(await activity.boundingBox()).y;
  await trigger.focus();
  await trigger.press('Enter');
  await expect(help).toHaveText(labels.completeHelp);
  await expect(help).toBeVisible();
  expect((await card.boundingBox()).height).toBe(height);
  expect((await activity.boundingBox()).y).toBe(activityTop);

  stats.hard=1;
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(card.locator('[data-ll-level-filter="hard"]')).toBeVisible();
  await expect(help).toBeVisible();
  await expect(trigger).toBeFocused();
  await trigger.press('Escape');
  await expect(help).toBeHidden();
  await trigger.click();
  await expect(help).toBeVisible();
  await trigger.click();
  await expect(help).toBeHidden();
});

for (const width of [390, 1240]) {
  test('completed level keeps the standard card colors and a green checkmark at '+width+'px',async({page})=>{
    await page.setViewportSize({width,height:850});
    await page.emulateMedia({reducedMotion:'reduce'});
    await mount(page,{signed:true,completed:true});
    const card=page.locator('[data-ll-level-card="1"].is-complete');
    const menu=card.locator(':scope > .ll-level-details'),toggle=menu.locator('summary.ll-level-details-toggle');
    const white=await paletteColor(card,'--ll-wp-card');
    const check=card.locator('.ll-level-complete-icon');
    const hardBadge=card.locator('[data-ll-level-filter="hard"] .ll-level-badge');
    const regularHardBadge=page.locator('[data-ll-level-card="2"] [data-ll-level-filter="hard"] .ll-level-badge');
    await expect(card).toHaveCSS('background-color',white);
    await expect(card).toHaveCSS('border-top-color',await paletteColor(card,'--ll-wp-border'));
    await expect(check).toBeVisible();
    await expect(check).toHaveCSS('background-color',await paletteColor(check,'--ll-wp-pill-green-text'));
    const red=await paletteColor(regularHardBadge,'--ll-wp-pill-red');
    await expect(hardBadge).toHaveCSS('background-color',red);
    await expect(regularHardBadge).toHaveCSS('background-color',red);
    const closed=await card.boundingBox();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded','true');
    await expect(menu).toHaveCSS('background-color',white);
    await expect(card).toHaveCSS('background-color',white);
    const innerEdges=await menu.evaluate(el=>{
      const card=el.parentElement,outer=card.getBoundingClientRect(),inner=el.getBoundingClientRect();
      return [inner.left-outer.left-card.clientLeft,outer.right-inner.right-card.clientLeft,
        outer.bottom-inner.bottom-parseFloat(getComputedStyle(card).borderBottomWidth)];
    });
    innerEdges.forEach(gap=>expect(Math.abs(gap)).toBeLessThan(1));
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded','false');
    await expect(menu).toHaveCSS('background-color','rgba(0, 0, 0, 0)');
    await expect(card).toHaveCSS('background-color',white);
    expect((await card.boundingBox()).height).toBeCloseTo(closed.height,0);
  });
}

test('only newly completed levels celebrate, retain their actions and remember completion on return',async({page,context})=>{
  await context.addInitScript(()=>{
    window.masterySounds=[];
    window.LLToolsDailyGoalFeedback={play:complete=>window.masterySounds.push(complete)};
  });
  const completionHistory={},oldLevel={total:4,mastered:4,working:0,new:0,practice_category_id:1,days:30};
  const stats={...oldLevel,total:8,mastered:7,working:1,practice_category_id:15};
  const options={signed:true,completionHistory,summary:{levels:{1:oldLevel,2:stats}}};
  await mount(page,options);
  const oldCard=page.locator('[data-ll-level-card="1"]'),card=page.locator('[data-ll-level-card="2"]');
  await expect(oldCard).toHaveClass(/is-complete/);
  await expect(oldCard).toHaveCSS('background-color',await paletteColor(oldCard,'--ll-wp-card'));
  await expect(oldCard.locator('.ll-level-complete + .ll-level-title')).toBeVisible();
  await expect(oldCard.locator('.ll-level-open')).toHaveAccessibleDescription('Level mastered');
  await expect(oldCard.locator(':scope > .ll-wordset-card__progress')).toHaveCount(0);
  await expect(oldCard.locator('.ll-level-activity')).toBeVisible();
  await expect.poll(()=>completionHistory).toEqual({1:1,2:0});
  await expect(page.locator('.is-celebrating')).toHaveCount(0);
  await expect(page.locator('[data-ll-level-confetti]')).toHaveCount(0);
  expect(await page.evaluate(()=>window.masterySounds)).toEqual([]);
  // Keep the unfinished bar open and focused when the quiz refresh reports the last learned word.
  await card.locator(':scope > .ll-wordset-card__progress summary').click();
  await page.evaluate(()=>{
    window.awards=[];
    document.addEventListener('animationstart',event=>{
      if(event.animationName==='ll-level-completion-sweep') window.awards.push(event.target.dataset.llLevelCard);
    });
  });
  stats.mastered=8;stats.working=0;
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect.poll(()=>page.evaluate(()=>window.awards)).toEqual(['2']);
  const burst=page.locator('[data-ll-level-confetti="2"]');
  await expect(burst.locator('i').first()).toBeAttached();
  const cardOrigin=await card.evaluate(el=>{
    const rect=el.getBoundingClientRect();
    return [(Math.max(0,rect.left)+Math.min(innerWidth,rect.right))/2,
      (Math.max(0,rect.top)+Math.min(innerHeight,rect.bottom))/2];
  });
  const burstOrigin=await burst.locator('i').first().evaluate(el=>[parseFloat(el.style.left),parseFloat(el.style.top)]);
  expect(burstOrigin[0]).toBeCloseTo(cardOrigin[0],0);
  expect(burstOrigin[1]).toBeCloseTo(cardOrigin[1],0);
  expect(await page.evaluate(()=>window.masterySounds)).toEqual([true]);
  await expect(card.locator('.ll-level-open')).toBeFocused();
  await expect(card.locator(':scope > .ll-wordset-card__progress')).toHaveCount(0);
  await card.locator('.ll-level-details-toggle').click();
  await expect(card.locator('.ll-level-fact dd.ll-level-metric-mastered')).toContainText('8');
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(card).not.toHaveClass(/is-celebrating/);
  expect(await page.evaluate(()=>window.awards)).toEqual(['2']);
  expect(await page.evaluate(()=>window.masterySounds)).toEqual([true]);
  const returning=await context.newPage();
  const requests=await mount(returning,options);
  await expect(returning.locator('.ll-level-card.is-complete')).toHaveCount(2);
  expect(requests.filter(request=>request.operation==='completion_seen')).toHaveLength(0);
  await expect(returning.locator('.is-celebrating')).toHaveCount(0);
  await expect(returning.locator('[data-ll-level-confetti]')).toHaveCount(0);
  expect(await returning.evaluate(()=>window.masterySounds)).toEqual([]);
  stats.total=9; stats.new=1;
  await returning.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  const updated=returning.locator('[data-ll-level-card="2"]');
  await expect(updated).not.toHaveClass(/is-complete/);
  await expect(updated.locator(':scope > .ll-wordset-card__progress')).toBeVisible();
  expect(completionHistory[2]).toBe(1);
});

test('an earned celebration below the fold waits until the card is visible',async({page})=>{
  await page.setViewportSize({width:390,height:300});
  const history={1:0,2:0};
  const reqs=await mount(page,{signed:true,completionHistory:history,summary:{
    levels:{1:{total:3,mastered:1,next_category_id:1,practice_category_id:2},2:{total:3,mastered:3,practice_category_id:15}}
  }});
  const card=page.locator('[data-ll-level-card="2"]');
  await expect(card).toHaveClass(/is-complete/);
  await expect(card).not.toBeInViewport();
  await expect(page.locator('[data-ll-level-confetti]')).toHaveCount(0);
  expect(reqs.filter(r=>r.operation==='completion_seen')).toHaveLength(0);
  await card.scrollIntoViewIfNeeded();
  await expect.poll(()=>history[2]).toBe(1);
  await expect(page.locator('[data-ll-level-notice]')).toContainText('Level 2');
  await expect(page.locator('[data-ll-level-confetti="2"]')).toHaveCount(1);
});

test('completed levels respect reduced motion, and empty or missing totals cannot earn a celebration',async({page})=>{
  await page.emulateMedia({reducedMotion:'reduce'});
  await page.addInitScript(()=>{
    window.masterySounds=[];
    window.LLToolsDailyGoalFeedback={play:complete=>window.masterySounds.push(complete)};
  });
  const history={1:0};
  await mount(page,{signed:true,completionHistory:history,summary:{levels:{1:{total:2,mastered:2},2:{total:0,mastered:0}}}});
  await expect(page.locator('.ll-level-card.is-complete')).toHaveCount(1);
  await expect(page.locator('.ll-level-card.is-celebrating')).toHaveCount(0);
  await expect.poll(()=>history).toEqual({1:1});
  await expect(page.locator('[data-ll-level-notice]')).toHaveText('Level 1 · Level mastered');
  await expect(page.locator('[data-ll-level-confetti]')).toHaveCount(0);
  expect(await page.evaluate(()=>window.masterySounds)).toEqual([true]);
});

test('loading lesson thumbnails and refreshing level stats preserve the learner’s open lesson progress and focus',async({page})=>{
  await page.emulateMedia({reducedMotion:'reduce'});
  let release;
  const until=new Promise(resolve=>{ release=resolve; });
  const stats={total:6,mastered:1,working:2,new:3,next_category_id:7,practice_category_id:7};
  const catalog=categories.map(cat=>({...cat,count:6,mastered_words:1,studied_words:3,new_words:3}));
  const requests=await mount(page,{signed:true,sparse:true,previewActions:true,categories:catalog,
    groups:[{level:1,categoryIds:[3,4,7],contentIds:[],nextId:7,practiceId:7}],
    summary:{levels:{1:stats}},holdPreview:{id:'3',until}});
  const card=page.locator('[data-ll-level-card="1"]');
  const levelBar=card.locator(':scope > .ll-wordset-card__progress');
  const lesson=card.locator('[data-ll-level-preview-category="3"]');
  const lessonBar=lesson.locator('.ll-wordset-card__progress');
  const toggle=lessonBar.locator('summary');
  try {
    await expect(levelBar.locator('summary')).toHaveAccessibleName('1 Learned, 2 In progress, 3 New');
    await card.locator('.ll-level-details-toggle').press('Enter');
    await expect.poll(()=>requests.some(r=>r.category_ids?.split(',').includes('3'))).toBe(true);
    await toggle.press('Enter');
    await expect(lessonBar).toHaveJSProperty('open',true);
  } finally { release(); }
  await expect(lesson.locator('img').first()).toBeVisible();
  await expect(lessonBar).toHaveJSProperty('open',true);
  await expect(toggle).toBeFocused();
  stats.mastered=2; stats.new=2;
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(levelBar.locator('summary')).toHaveAccessibleName('2 Learned, 2 In progress, 2 New');
  await expect(levelBar).toHaveJSProperty('open',false);
  await expect(lessonBar).toHaveJSProperty('open',true);
  await expect(toggle).toBeFocused();
});

test('an expanded level waits for the reviewed Self Check recording before offering the button', async ({page})=>{
  let release;
  const pauseThumbnails = new Promise(resolve => { release = resolve; });
  await mount(page,{sparse:true,pauseThumbnails,previewActions:['practice','self-check'],groups:[
    {level:1,categoryIds:[3,4,5],contentIds:[],nextId:3,practiceId:3,modes:['practice']}
  ]});
  const card=page.locator('[data-ll-level-card="1"]');
  await card.locator('.ll-level-details-toggle').press('Enter');
  const preview=card.locator('.ll-level-lesson-previews .ll-wordset-card').first();
  await expect(preview.locator('[data-mode="practice"]')).toBeVisible();
  await expect(preview.locator('[data-mode="self-check"]')).toHaveCount(0);
  release();
  await expect(preview.locator('[data-mode="self-check"]')).toBeVisible();
});

for (const width of [320,390,600,1240]) {
  test('expanded level previews use normal lesson cards and link and launch at '+width+'px',async({page})=>{
    await page.setViewportSize({width,height:850});
    await page.emulateMedia({reducedMotion:'reduce'});
    await instrumentQuiz(page);
    const catalog=categories.map(cat=>({...cat,listening_supported:true}));
    const scoped=[3,4,5,6,7,8];
    const requests=await mount(page,{sparse:true,previewActions:true,categories:catalog,groups:[
      {level:1,categoryIds:scoped,contentIds:[],nextId:7,practiceId:7,modes:['listening']},
      {level:2,categoryIds:[15],contentIds:[],nextId:15,practiceId:15,modes:['listening']}
    ]});
    const card=page.locator('[data-ll-level-card="1"]');
    const preview=card.locator('.ll-level-lessons');
    const lessons=preview.locator('.ll-level-lesson-previews .ll-wordset-card');
    const seeAll=preview.getByRole('button',{name:'See all lessons · Level 1'});
    const fetches=()=>requests.filter(req=>req.action==='ll_tools_wordset_page_lazy_cards');
    const previewIds=()=>fetches().flatMap(req=>String(req.category_ids).split(',').map(Number)).filter(id=>id===3 || id===4);
    await expect(card.locator('.ll-level-activity img').first()).toBeVisible();
    expect(previewIds()).toEqual([]);
    await expect(preview).toBeHidden();
    await card.locator('.ll-level-details-toggle').press('Enter');
    await expect(preview.getByRole('heading',{name:'Lessons in this level'})).toBeVisible();
    await expect(lessons).toHaveCount(2);
    await expect(lessons.getByRole('checkbox')).toHaveCount(0);
    const links=lessons.locator('a.ll-wordset-card__heading');
    await expect(links).toHaveText(['Lesson 3','Lesson 4']);
    await expect(links.first()).toHaveAttribute('href','/lesson/3');
    await expect(links.nth(1)).toHaveAttribute('href','/lesson/4');
    await expect(lessons.first().locator('img').first()).toBeVisible();
    expect([...new Set(previewIds())].sort()).toEqual([3,4]);
    expect(fetches().every(req=>req.preview_limit==='2' && req.category_ids)).toBe(true);
    expect(requests.filter(req=>req.action==='ll_get_words_by_category' || req.action==='ll_get_flashcard_payload_page')).toEqual([]);
    await expect(seeAll).toBeVisible();
    await expect(seeAll.locator('svg').first()).toBeVisible();
    const modes=await card.locator('.ll-level-quiz-section').boundingBox();
    const details=await card.locator('.ll-level-detail-header').boundingBox();
    const section=await preview.boundingBox();
    expect(modes.y+modes.height).toBeLessThanOrEqual(section.y+1);
    expect(section.y+section.height).toBeLessThanOrEqual(details.y+1);
    const first=await lessons.first().boundingBox(), second=await lessons.nth(1).boundingBox(), browse=await seeAll.boundingBox();
    if(width>=1000) {
      expect(Math.abs(first.y-second.y)).toBeLessThan(2);
      expect(browse.x).toBeGreaterThanOrEqual(second.x+second.width);
      expect(browse.y+browse.height).toBeGreaterThan(second.y);
      expect(browse.y).toBeLessThan(second.y+second.height);
    } else {
      expect(second.width).toBeCloseTo(first.width,0);
      expect(second.x).toBeCloseTo(first.x,0);
      expect(second.y).toBeGreaterThan(first.y+first.height);
      expect(browse.y).toBeGreaterThanOrEqual(second.y+second.height);
      expect(browse.x+browse.width).toBeLessThanOrEqual(width);
    }
    const cardStyle = (lesson) => lesson.evaluate(element => {
      const style=getComputedStyle(element);
      return {padding:style.padding,borderRadius:style.borderRadius,gap:style.gap};
    });
    const previewStyle=await cardStyle(lessons.first());
    await expect(lessons.first().locator('.ll-wordset-card__progress')).toBeVisible();
    await lessons.first().locator('[data-ll-wordset-category-mode][data-mode="listening"]').click();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.map(q=>[q.mode,q.categories]))).toEqual([['listening',['Lesson 3']]]);
    await seeAll.click();
    await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','level');
    const grid=page.locator('[data-ll-wordset-main-grid]');
    await expect(grid.locator('article:visible')).toHaveCount(scoped.length);
    expect(await grid.locator('article:visible').evaluateAll(items=>items.map(el=>Number(el.dataset.catId)))).toEqual(scoped);
    const catalogCard=grid.locator('.ll-wordset-card[data-cat-id="3"]');
    expect(previewStyle).toEqual(await cardStyle(catalogCard));
    const catalogBox=await catalogCard.boundingBox();
    expect(first.width).toBeCloseTo(Math.min(section.width,catalogBox.width),0);
    await page.getByRole('button',{name:'Back',exact:true}).click();
    await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','home');
    await expect(seeAll).toBeVisible();
    await links.first().click();
    await expect(page).toHaveURL(/\/lesson\/3$/);
  });
}

for (const width of [360,1240]) {
  test('level thumbnails and status flags reserve their space on delayed responses at '+width+'px',async({page})=>{
    await page.setViewportSize({width,height:820});
    await page.emulateMedia({reducedMotion:width===360 ? 'reduce' : 'no-preference'});
    let showSummary, showUrls, showImages;
    const pauseSummary=new Promise(resolve=>{showSummary=resolve;});
    const pauseThumbnails=new Promise(resolve=>{showUrls=resolve;});
    const pauseImages=new Promise(resolve=>{showImages=resolve;});
    const row={total:10,mastered:4,working:3,new:3,due:2,hard:1,starred:3,next_category_id:1,learn_word_count:3,practice_category_id:2};
    await mount(page,{signed:true,sparse:true,pauseSummary,pauseThumbnails,pauseImages,
      summary:{levels:{1:row,2:{...row,due:0,hard:0,starred:0,next_category_id:15}}}});
    const first=page.locator('[data-ll-level-card="1"]');
    const badges=first.locator('.ll-level-badges');
    const placeholders=badges.locator('.ll-level-sheen');
    await expect(placeholders).toHaveCount(1);
    await expect(badges).toHaveAttribute('aria-hidden','true');
    await expect(first.locator('[data-ll-level-filter]')).toHaveCount(0);
    const animation=width===360 ? 'none' : 'll-wordset-skeleton-shimmer';
    await expect(placeholders.first()).toHaveCSS('animation-name',animation);
    const heightBefore=(await badges.boundingBox()).height;
    showSummary();
    await expect(first.locator('[data-ll-level-filter]')).toHaveCount(3);
    await expect(placeholders).toHaveCount(0);
    expect((await badges.boundingBox()).height).toBe(heightBefore);
    await expect(page.locator('[data-ll-level-card="2"] .ll-level-badges')).toHaveCount(0);
    const learn=first.locator('[data-ll-level-action="learn"]');
    const loading=learn.locator('.ll-level-thumb-slot.ll-level-sheen:visible');
    await expect(loading).toHaveCount(2);
    await expect(loading.first()).toHaveCSS('animation-name',animation);
    const dimensions=()=>learn.evaluate(el=>{
      const label=el.querySelector('.ll-level-action-name').getBoundingClientRect();
      const button=el.getBoundingClientRect();
      return [label.left-button.left,label.top-button.top,button.height];
    });
    const before=await dimensions();
    showUrls();
    await expect(learn.locator('img.ll-level-thumb')).toHaveCount(2);
    await expect(loading).toHaveCount(2);
    await expect(learn.locator('img').first()).toHaveCSS('opacity','0');
    showImages();
    await expect(loading).toHaveCount(0);
    await expect(learn.locator('img').first()).toHaveCSS('opacity','1');
    expect(await dimensions()).toEqual(before);
  });
}

test('progressive summaries keep ready cards and their loaded photos in place as other levels arrive',async({page})=>{
  await page.emulateMedia({reducedMotion:'reduce'});
  const row={total:10,studied:5,mastered:3,working:2,new:5,days:30,next_category_id:1,practice_category_id:2};
  const other={...row,next_category_id:15,practice_category_id:0};
  const levels=[...groups,{...groups[1],level:3},{...groups[1],level:4}];
  const response=data=>({json:{success:true,data}});
  const partial=(ready,rows)=>response({preparing:true,ready_levels:ready,ready_lessons:ready.length,levels:rows});
  let second,third,last;
  const responses=[partial([1],{1:row}),new Promise(resolve=>{second=resolve;}),
    new Promise(resolve=>{third=resolve;}),new Promise(resolve=>{last=resolve;})];
  await mount(page,{signed:true,groups:levels,previews:{1:['/thumbnail.svg','/thumbnail-two.svg']},
    summaryResponses:responses});
  const card=id=>page.locator('[data-ll-level-card="'+id+'"]');
  const learn=id=>card(id).locator('[data-ll-level-action="learn"]');
  const photo=learn(1).locator('img').first();
  await expect(photo).toHaveCSS('opacity','1');
  const loadedPhoto=await photo.elementHandle();
  const readyCard=await card(1).elementHandle();
  await learn(1).focus();
  second(partial([1,2],{2:other}));
  await expect(learn(2)).toBeVisible();
  await expect(learn(1)).toBeFocused();
  expect(await card(1).evaluate((node,original)=>node===original,readyCard)).toBe(true);
  expect(await photo.evaluate((node,original)=>node===original,loadedPhoto)).toBe(true);

  await card(1).locator('.ll-level-details-toggle').click();
  const interval=card(1).locator('input[type=number]');
  await interval.fill('45');
  third(partial([1,2,3],{1:{...row},3:other}));
  await expect(learn(3)).toBeVisible();
  last(response({levels:{1:{...row,hard:1},2:other,3:other,4:other}}));
  await expect(learn(4)).toBeVisible();
  await expect(interval).toBeFocused();
  await expect(interval).toHaveValue('45');
  await interval.blur();
  await expect(card(1).locator('[data-ll-level-filter="hard"]')).toBeVisible();
  expect(await photo.evaluate((node,original)=>node===original,loadedPhoto)).toBe(true);
  await expect(photo).toHaveCSS('opacity','1');
});

test('a returning learner sees the last rendered badge count for each level throughout partial loading',async({page})=>{
  const row = {total:10,mastered:2,working:8,due:0,hard:2,starred:1,practice_category_id:2};
  const options = {signed:true,badgeCookie:'ll_level_badges_fixture',groups:[...groups,{...groups[1],level:3}],
    summary:{levels:{1:row,2:{...row,hard:0,starred:0},3:{...row,due:1}}}};
  const saved = async ()=>(await page.context().cookies(base)).find(cookie=>cookie.name===options.badgeCookie)?.value;
  await mount(page,options);
  await expect.poll(saved).toBe('203');

  let releaseInitial,releaseRest;
  options.pauseSummary=new Promise(resolve=>{releaseInitial=resolve;});
  options.partialSummary=new Promise(resolve=>{releaseRest=resolve;});
  options.summary.levels[2].starred=1;
  const chips=(level,selector)=>page.locator('[data-ll-level-card="'+level+'"] '+selector);
  try {
    await page.reload();
    for(const [level,count] of [[1,2],[2,0],[3,3]]) {
      await expect(chips(level,'.ll-level-badge-placeholder')).toHaveCount(count);
    }
    releaseInitial();
    await expect(chips(1,'[data-ll-level-filter]')).toHaveCount(3);
    await expect(chips(3,'.ll-level-badge-placeholder')).toHaveCount(3);
    await expect.poll(saved).toBe('303');
  } finally { releaseInitial(); releaseRest(); }
  await expect(chips(2,'[data-ll-level-filter]')).toHaveCount(1);
  await expect.poll(saved).toBe('213');
});

for (const width of [390,412]) test('a returning learner keeps the same row positions while two actions and completed levels reload at '+width+'px',async({page})=>{
  await page.setViewportSize({width,height:950});
  const row={total:10,mastered:2,studied:8,working:6,new:2,hard:1,starred:0,due:0,
    next_category_id:1,practice_category_id:2,days:30};
  const options={signed:true,badgeCookie:'ll_level_return_geometry',
    groups:[...groups,{...groups[1],level:3,categoryIds:[16],nextId:16,practiceId:16}],
    summary:{levels:{1:row,2:{...row,mastered:10,studied:10,working:0,new:0,starred:1,due:1,next_category_id:0,practice_category_id:15},
      3:{...row,next_category_id:16,practice_category_id:0}},review:dailyReview(goal('learn',2))}};
  const card=id=>page.locator('[data-ll-level-card="'+id+'"]');
  const top=id=>card(id).evaluate(node=>node.getBoundingClientRect().top);
  await mount(page,options);
  await expect(card(2)).toHaveClass(/is-complete/);
  await expect.poll(async ()=>(await page.context().cookies(base)).find(cookie=>cookie.name===options.badgeCookie + '_rows')?.value).toBe('432');
  const positions=await Promise.all([1,2,3].map(top));

  let resume;
  options.holdSummary=new Promise(resolve=>{resume=resolve;});
  options.completedLevels={2:true};
  try {
    await page.reload();
    await expect(card(1).locator('.ll-level-activities .ll-level-placeholder')).toHaveCount(2);
    await expect(card(2).locator('.ll-level-complete-trigger')).toBeVisible();
    await expect(card(2).locator('.ll-wordset-card__progress')).toHaveCount(0);
    await expect(card(2)).toHaveClass(/is-complete/);
    await expect(card(2)).toHaveCSS('background-color',await paletteColor(card(2),'--ll-wp-card'));
    for (const [index,position] of positions.entries()) {
      expect(Math.abs(await top(index + 1) - position)).toBeLessThanOrEqual(1);
    }
  } finally { resume(); }
  await expect(card(2)).toHaveClass(/is-complete/);
  for (const [index,position] of positions.entries()) {
    expect(Math.abs(await top(index + 1) - position)).toBeLessThanOrEqual(1);
  }
});

test('an unverified completion hint cannot hide newly added words',async({page})=>{
  let resume;
  const holdSummary=new Promise(resolve=>{resume=resolve;});
  const badgeCookie='ll_level_unverified_geometry';
  await page.context().addCookies([{name:badgeCookie+'_rows',value:'33',url:base}]);
  try {
    await mount(page,{signed:true,badgeCookie,holdSummary,completedLevels:{2:true}});
    const unverified=page.locator('[data-ll-level-card="1"]');
    const verified=page.locator('[data-ll-level-card="2"]');
    await expect(unverified.locator('.ll-wordset-card__progress-track.is-loading')).toBeVisible();
    await expect(unverified).not.toHaveClass(/is-complete/);
    await expect(verified.locator('.ll-level-complete-trigger')).toBeVisible();
    resume();
    await expect(verified).not.toHaveClass(/is-complete/);
    await expect(verified.locator('.ll-wordset-card__progress-toggle')).toBeVisible();
  } finally { resume(); }
});

test('empty previews, failed lookups and broken images leave no loading sheen or broken image',async({page})=>{
  for (const thumbnailLookupFails of [false,true]) {
    const view=await page.context().newPage();
    await mount(view,{sparse:true,thumbnailLookupFails,
      serverPreviews:{1:[],15:['/thumbnail-broken']},previews:{15:['/thumbnail-broken']}});
    const slots=view.locator('.ll-level-thumb-slot');
    await expect(slots.first()).toBeVisible();
    await expect(view.locator('.ll-level-thumb-slot.ll-level-sheen')).toHaveCount(0);
    await expect(view.locator('img.ll-level-thumb')).toHaveCount(0);
    await expect(view.locator('.ll-level-badge-placeholder')).toHaveCount(0);
    await view.close();
  }
});

test('scrolling to later levels resolves thumbnail slots without IntersectionObserver',async({page})=>{
  await page.addInitScript(()=>{delete window.IntersectionObserver;});
  await page.setViewportSize({width:360,height:650});
  const manyLevels=categories.map(item=>({level:item.id,categoryIds:[item.id],contentIds:[],nextId:item.id}));
  const reqs=await mount(page,{groups:manyLevels,sparse:true});
  const last=page.locator('[data-ll-level-card="16"]');
  const lookups=()=>reqs.filter(req=>req.action==='ll_tools_wordset_page_lazy_cards' && req.category_ids)
    .flatMap(req=>req.category_ids.split(',').map(Number));
  await expect.poll(lookups).toContain(1);
  expect(lookups()).not.toContain(16);
  await last.scrollIntoViewIfNeeded();
  await expect.poll(lookups).toContain(16);
  await expect(last.locator('.ll-level-thumb')).toHaveCount(2);
  await expect(last.locator('.ll-level-thumb-slot.ll-level-sheen:visible')).toHaveCount(0);
});

test('Starred Words recommendations only use the selected word thumbnails',async({page})=>{
  await page.setViewportSize({width:1100,height:850});
  const first = ['/thumbnail-starred-tulip.webp','/thumbnail-starred-pear.webp'];
  const activity = {category_ids:[1,2],focus:'starred',word_count:5,thumbnail_urls:first};
  const summary = {levels:{1:{total:12,mastered:10,studied:12,working:2,new:0,starred:5,
    next_category_id:1,learn_word_count:5,practice_category_id:1,practice_activity:activity}}};
  const requests = await mount(page,{signed:true,sparse:true,summary,
    previews:{1:['/thumbnail-category-finch.webp']},
    serverPreviews:{1:['/thumbnail-category-lamb.webp'],2:['/thumbnail-category-apple.webp']}});
  const card = page.locator('[data-ll-level-card="1"]');
  const practice = card.locator('[data-ll-level-action="practice"]');
  const learning = card.locator('[data-ll-level-action="learn"] .ll-level-thumb');
  const pictures = practice.locator('.ll-level-thumb');
  const pictureUrls = () => pictures.evaluateAll(images => images.map(image => image.getAttribute('src')));
  await expect.poll(pictureUrls).toEqual(first);
  await expect(learning.nth(1)).toHaveAttribute('src','/thumbnail-category-lamb.webp');

  const one = ['/thumbnail-starred-pear.webp'];
  const updates = [
    {count:4,urls:one,visible:one},
    {count:3,urls:['/thumbnail-broken'],visible:[]},
    {count:2,urls:[],visible:[]},
    {count:1,visible:[]}
  ];
  for (const {count,urls,visible} of updates) {
    activity.word_count = count;
    activity.word_count_label = count + (count === 1 ? ' word' : ' words');
    if (urls) activity.thumbnail_urls = urls;
    else delete activity.thumbnail_urls;
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await expect(practice).toHaveAccessibleName('Practice · Starred words · ' + activity.word_count_label);
    await expect.poll(pictureUrls).toEqual(visible);
    await expect(practice.locator('.ll-level-thumb-slot.ll-level-sheen')).toHaveCount(0);
  }
  const categoryLookups = requests.filter(request => request.action === 'll_tools_wordset_page_lazy_cards' && request.category_ids)
    .flatMap(request => request.category_ids.split(','));
  expect(categoryLookups).toContain('1');
  expect(categoryLookups).not.toContain('2');
});

test('photos stay distinct, represent mixed Practice and use one image when only one exists',async({page})=>{
  await page.setViewportSize({width:1240,height:820});
  const previews={1:['/thumbnail-family-150x150.webp'],2:['/thumbnail-cat.webp','/thumbnail-dog.webp'],15:['/thumbnail-bird.webp']};
  const serverPreviews={1:['/thumbnail-family-300x300.webp','/thumbnail-house.webp'],15:['/thumbnail-bird.webp']};
  await mount(page,{signed:true,overlap:true,sparse:true,previews,serverPreviews});
  const card=page.locator('[data-ll-level-card="1"]');
  const mixed=card.locator('[data-ll-level-action="practice"]');
  const learning=card.locator('[data-ll-level-action="learn"]');
  const practice=mixed.locator('.ll-level-thumb');
  await expect(practice).toHaveCount(2);
  await expect(practice.nth(0)).toHaveAttribute('src','/thumbnail-cat.webp');
  await expect(practice.nth(1)).toHaveAttribute('src','/thumbnail-family-150x150.webp');
  const learn=learning.locator('.ll-level-thumb');
  await expect(learn).toHaveCount(2);
  await expect(learn.nth(1)).toHaveAttribute('src','/thumbnail-house.webp');
  await expect(mixed).toHaveAccessibleName('Practice · Words in progress · 2 words');
  await expect(mixed.locator('.ll-level-action-focus')).toHaveText('Words in progress');
  await expect(mixed.locator('.ll-level-action-name')).toHaveText('2 words');
  expect((await learn.first().boundingBox()).width).toBeGreaterThanOrEqual(48);
  await expect(page.locator('[data-ll-level-card="2"] [data-ll-level-action="learn"] .ll-level-thumb')).toHaveCount(1);
  for (const width of [1240,390,320]) {
    await page.setViewportSize({width,height:820});
    for (const [name,button] of [['Learn',learning],['Practice',mixed]]) {
      const mode=button.locator(':scope > .ll-level-activity-mode:first-child .ll-level-mode-icon');
      const caption=button.locator('.ll-level-mode-caption');
      await expect(caption).toHaveText(name);
      await expect(caption).toBeVisible();
      const arrow=button.locator(':scope > .ll-level-glyph--forward:last-child');
      await expect(mode).toHaveAttribute('aria-hidden','true');
      await expect(arrow).toHaveAttribute('aria-hidden','true');
      await expect(arrow).toHaveAttribute('focusable','false');
      const firstPhoto=button.locator('.ll-level-thumb:visible').first();
      const lastPhoto=button.locator('.ll-level-thumb:visible').last();
      const [icon,captionBox,first,last,label,go,control]=await Promise.all(
        [mode,caption,firstPhoto,lastPhoto,button.locator('.ll-level-action-name'),arrow,button].map(node=>node.boundingBox())
      );
      expect(icon.x).toBeGreaterThanOrEqual(control.x);
      expect(first.x).toBeGreaterThan(icon.x+icon.width);
      expect(icon.width).toBeLessThan(first.width);
      expect(captionBox.y).toBeGreaterThanOrEqual(icon.y+icon.height);
      expect(Math.abs(captionBox.x+captionBox.width/2-icon.x-icon.width/2)).toBeLessThan(1);
      expect(label.x).toBeGreaterThan(last.x+last.width);
      expect(go.x).toBeGreaterThan(label.x+label.width);
      expect(go.x+go.width).toBeLessThanOrEqual(control.x+control.width);
    }
  }
  await page.addStyleTag({content:'.ll-wordset-page .ll-level-activity {width:190px}'});
  await expect(practice.nth(0)).toBeVisible();
  await expect(practice.nth(1)).toBeHidden();
  await page.locator('html').evaluate(el=>el.dir='rtl');
  const forward=mixed.locator('.ll-level-glyph--forward');
  await expect(forward).toHaveCSS('transform','matrix(-1, 0, 0, 1, 0, 0)');
  const icon=await mixed.locator('.ll-level-mode-icon').boundingBox();
  const picture=await practice.first().boundingBox();
  const label=await mixed.locator('.ll-level-action-name').boundingBox();
  const arrow=await forward.boundingBox();
  expect(icon.x).toBeGreaterThan(picture.x+picture.width);
  expect(label.x).toBeGreaterThan(arrow.x+arrow.width);
});

test('focused level Practice uses consistent captions and word counts with matching progress colors', async ({page}) => {
  const scenarios = [
    {focus:'mastered', status:'mastered', color:'green', heading:'Learned words', several:true},
    {focus:'working', status:'studied', color:'blue', heading:'Words in progress', several:true},
    {focus:'hard', status:'hard', color:'red', heading:'Hard words', several:true},
    {focus:'unseen', status:'new', color:'slate', heading:'New words', several:true},
    {focus:''},
    {focus:'starred', status:'starred', color:'gold', heading:'Starred words', count:1, countLabel:'1 word', preview:'/thumbnail-starred-word.webp'},
    {focus:'working', status:'studied', color:'blue', heading:'Words in progress'},
    {focus:'mixed', status:'studied', color:'blue', heading:'New and in progress'}
  ];
  const groups = scenarios.map((scenario,index) => {
    const cid = 2 * index + 1;
    return {level:index + 1,categoryIds:[cid,cid + 1],contentIds:[],practiceId:cid,modes:['practice']};
  });
  const levels = {};
  groups.forEach(({level,categoryIds,practiceId},index) => {
    const {focus,several,count=12,countLabel='12 words',preview} = scenarios[index];
    levels[level] = {total:25,mastered:12,working:6,new:7,studied:18,next_category_id:0,practice_category_id:practiceId,
      practice_activity:{category_ids:several ? categoryIds : [practiceId],word_count:count,word_count_label:countLabel,
        focus,...(preview ? {thumbnail_urls:[preview]} : {})}};
  });
  Object.assign(levels[1],{due:3,hard:2,starred:4,due_category_id:1});
  const previews=Object.fromEntries(groups.flatMap(group=>group.categoryIds).map(id=>[id,['/thumbnail-first-'+id,'/thumbnail-second-'+id]]));
  await mount(page,{signed:true,groups,summary:{levels},previews,modeUi:{practice:{svg:practiceIcon}}});
  const cards=page.locator('[data-ll-level-card]');
  for (const [index,{status,color,heading,countLabel='12 words',preview}] of scenarios.entries()) {
    const name=['Practice',heading,countLabel].filter(Boolean).join(' · ');
    const button=cards.nth(index).getByRole('button',{name,exact:true});
    const detail=button.locator('.ll-level-action-name');
    await expect(detail).toHaveText(countLabel);
    const thumbnails=button.locator('.ll-level-thumb');
    await expect(thumbnails).toHaveCount(preview ? 1 : 2);
    if (preview) await expect(thumbnails).toHaveAttribute('src',preview);
    const caption=button.locator('.ll-level-mode-caption');
    const focus=button.locator('.ll-level-action-focus');
    await expect(caption).toHaveText('Practice');
    if (heading) {
      await expect(focus).toHaveText(heading);
      const [headingRect,detailRect]=await Promise.all([focus.boundingBox(),detail.boundingBox()]);
      expect(headingRect.y+headingRect.height).toBeLessThanOrEqual(detailRect.y);
    } else await expect(focus).toHaveCount(0);
    const question=button.locator('.ll-level-mode-icon svg path').first();
    await expect(question).toBeVisible();
    if (status) {
      await expect(button).toHaveClass(new RegExp('ll-level-metric-'+status));
      const tint=await paletteColor(button,'--ll-wp-pill-'+color);
      const ink=await paletteColor(button,'--ll-wp-pill-'+color+'-text');
      const border=await paletteColor(button,'--ll-wp-pill-'+color+'-border');
      await expect(button).toHaveCSS('background-color',tint);
      await expect(button).toHaveCSS('border-top-color',border);
      await expect(button).toHaveCSS('color',ink);
      await expect(question).toHaveCSS('fill',ink);
      if (index===0) {
        await button.hover();
        await expect(button).toHaveCSS('border-top-color',border);
        await page.mouse.move(0,0);
      }
    } else {
      await expect(button).not.toHaveClass(/ll-level-metric-/);
      await expect(button).toHaveCSS('background-color',await paletteColor(button,'--ll-wp-card'));
      await expect(question).toHaveCSS('fill','rgb(29, 77, 153)');
    }
  }

  for (const width of [1240,390,320]) {
    await page.setViewportSize({width,height:820});
    const primary=cards.locator('.ll-level-activity[data-ll-level-action="practice"]');
    for (const button of await primary.all()) {
      expect(await button.evaluate(el=>el.getBoundingClientRect().right <= window.innerWidth && el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    }
  }

  await cards.first().locator('.ll-level-details-toggle').click();
  const manual=cards.first().getByRole('button',{name:'Practice: Level 1',exact:true});
  await expect(manual).toBeEnabled();
  await expect(manual).not.toHaveClass(/ll-level-metric-/);
  await expect(manual.locator('.ll-level-mode-icon svg path').first()).toHaveCSS('fill','rgb(29, 77, 153)');
  await manual.hover();
  const mouseHover=await page.evaluate(()=>matchMedia('(hover: hover) and (pointer: fine)').matches && !matchMedia('(any-pointer: coarse)').matches);
  await expect(manual).toHaveCSS('border-top-color',await paletteColor(manual,mouseHover ? '--ll-wp-accent-border' : '--ll-wp-border'));

  for (const [filter,color] of [['hard','red'],['due','purple'],['starred','gold']]) {
    const badge=cards.first().locator('[data-ll-level-filter="'+filter+'"]');
    const border=await paletteColor(badge,'--ll-wp-pill-'+color+'-border');
    await badge.hover();
    await expect(badge.locator('.ll-level-badge')).toHaveCSS('border-top-color',border);
    await badge.click();
    const practice=page.locator('#'+await badge.getAttribute('aria-controls')).getByRole('button',{name:/^Practice/});
    const label=practice.getByText('Practice',{exact:true});
    await expect(label).toBeVisible();
    await expect(practice).toHaveCSS('border-top-color',border);
    await expect(label).toHaveCSS('color',await paletteColor(label,'--ll-wp-pill-'+color+'-text'));
    const textColor=await label.evaluate(el=>getComputedStyle(el).color);
    const glyph=practice.locator('.ll-level-mode-icon svg path');
    const ink=()=>glyph.evaluateAll(paths=>paths.map(path=>getComputedStyle(path).fill));
    expect(await ink()).toEqual([textColor,textColor]);
    if (await page.evaluate(()=>matchMedia('(hover: hover)').matches)) {
      await practice.hover();
      await expect(practice).toHaveCSS('border-top-color',border);
      expect(await ink()).toEqual([textColor,textColor]);
    }
  }
});

test('the progress header compacts one row and balances two rows when more room is needed', async ({page}) => {
  await page.setViewportSize({width:480,height:640});
  let finishSummary;
  const pauseSummary = new Promise(resolve => { finishSummary = resolve; });
  const due = 123456789;
  await mount(page, {signed:true,progressMini:true,pauseSummary,
    summary:{due,review:dailyReview(goal('due',64)),levels:{}}});
  const progress = page.getByRole('link',{name:'Open progress'});
  const duePill = progress.locator('.ll-wordset-progress-pill--older');
  const pillRows = () => progress.evaluate(el => {
    const rows = new Map();
    for (const pill of el.children) {
      const y = pill.getBoundingClientRect().top;
      rows.set(y, (rows.get(y) || 0) + 1);
    }
    return [...rows.values()];
  });
  await expect(duePill).toHaveClass(/is-loading/);
  await expect.poll(pillRows).toEqual([6]);
  const regularWidth = await progress.evaluate(el => el.getBoundingClientRect().width);
  await page.setViewportSize({width:Math.floor(regularWidth)+10,height:640});
  await expect(progress).toHaveClass(/is-compact/);
  await expect.poll(pillRows).toEqual([6]);

  finishSummary();
  await expect(duePill).toHaveText('123,456,789');
  await expect.poll(pillRows).toEqual([3,3]);
  await progress.evaluate(el => { el.closest('header').dir = 'rtl'; });
  await expect.poll(pillRows).toEqual([3,3]);
  expect(await progress.evaluate(el => {
    const outer = el.getBoundingClientRect();
    const tools = el.parentElement.getBoundingClientRect();
    const pills = Array.from(el.children, pill => pill.getBoundingClientRect());
    return outer.width < tools.width - 30 &&
      Math.min(...pills.map(pill => pill.left)) - outer.left < 7 &&
      outer.right - Math.max(...pills.map(pill => pill.right)) < 7 &&
      pills[0].left > pills[1].left;
  })).toBe(true);

  await page.setViewportSize({width:480,height:640});
  await expect.poll(pillRows).toEqual([6]);
  await expect(progress).not.toHaveClass(/is-compact|is-balanced/);
});

test('the due count has the same trailing space as the other progress pills', async ({page}) => {
  await page.setViewportSize({width:480,height:640});
  await mount(page, {signed:true,progressMini:true});
  const progress = page.getByRole('link',{name:'Open progress'});
  const due = progress.locator('[data-ll-progress-mini-due]');
  const hard = progress.locator('[data-ll-progress-mini-hard]');
  const trailingSpace = value => value.evaluate(el => el.parentElement.getBoundingClientRect().right - el.getBoundingClientRect().right);
  await expect(due).toHaveText('2');
  await expect(progress).not.toHaveClass(/is-compact/);
  expect(await trailingSpace(due)).toBeCloseTo(await trailingSpace(hard),0);

  const regularWidth = await progress.evaluate(el => el.getBoundingClientRect().width);
  await page.setViewportSize({width:Math.floor(regularWidth)+10,height:640});
  await expect(progress).toHaveClass(/is-compact/);
  expect(await trailingSpace(due)).toBeCloseTo(await trailingSpace(hard),0);
});

test("Today's goals shows parallel progress and keeps the full due backlog in the header",async({page})=>{
  const row={total:900,mastered:800,working:80,new:20,studied:880,due:681,next_category_id:1,practice_category_id:2,due_category_id:3,days:90,
    due_activity:{session_word_ids:Array.from({length:12},(_,i)=>i+1)}};
  const summary={due:681,review:dailyReview(goal('due',64,12),goal('working',21,6),goal('hard',5),
    goal('starred',8),goal('least_recent',5,0,'mastered')),
    levels:{1:row,2:{...row,due:0,next_category_id:15,practice_category_id:15,due_category_id:0}}};
  const requests=await mount(page,{signed:true,summary,progressMini:true,modeUi:{practice:{svg:practiceIcon}}});
  const board=dailyBoard(page);
  const track=board.locator('[data-ll-daily-track]');
  const dueGoal=dailyTile(page);
  const progress=page.getByRole('link',{name:'Open progress'});
  const due=progress.locator('[data-ll-progress-mini-due]');
  await expect(board.getByRole('heading',{name:/Today.?s goals/i})).toBeVisible();
  await expect(due).toHaveText('681');
  await expect(progress).toHaveAttribute('aria-description','Due for review · 681');
  await expect(dueGoal.locator('img')).toHaveCount(0);
  await expectDailyCount(dueGoal,12,64);
  await expectDailyCount(dailyTile(page,'working'),6,21);
  expect(await track.locator('[data-ll-daily-goal]').evaluateAll(nodes=>nodes.map(node=>node.dataset.llDailyGoal)))
    .toEqual(['due','working','hard','starred','least_recent']);
  for (const [reason,status,title,color] of [['due','older',labels.reviewAll,'purple'],['working','studied',labels.working,'blue'],
    ['hard','hard',labels.hard,'red'],['starred','starred',labels.starred,'gold'],['least_recent','mastered',labels.practiceLearned,'green']]) {
    const tile=dailyTile(page,reason);
    await expect(tile).toHaveAccessibleName(new RegExp(title));
    await expect(tile).toHaveClass(new RegExp('ll-level-metric-'+status));
    await expect(tile).toHaveCSS('border-top-color',await paletteColor(tile,'--ll-wp-pill-'+color+'-border'));
    await expect(tile.locator('.ll-level-daily-icon')).toBeVisible();
  }
  const learned=dailyTile(page,'least_recent');
  const question=learned.locator('.ll-level-daily-icon svg path').first();
  await expect(question).toHaveCSS('fill',await paletteColor(learned,'--ll-wp-pill-green-text'));
  if (await page.evaluate(()=>matchMedia('(hover: hover) and (pointer: fine)').matches)) {
    await learned.hover();
    const border=await paletteColor(learned,'--ll-wp-pill-green-border');
    await expect(learned).toHaveCSS('border-top-color',border);
    expect(await learned.evaluate(el=>getComputedStyle(el).boxShadow)).toContain(border);
  }
  await expect(page.locator('.is-suggested')).toHaveCount(0);

  await page.setViewportSize({width:320,height:640});
  expect(await board.evaluate(el=>el.getBoundingClientRect().right)).toBeLessThanOrEqual(320);
  expect(await track.evaluate(el=>el.scrollWidth>el.clientWidth)).toBe(true);
  await dueGoal.focus();
  await dueGoal.press('ArrowRight');
  const working=dailyTile(page,'working');
  await expect(working).toBeFocused();
  await working.press('End');
  await expect(learned).toBeFocused();
  await expect(learned).toBeInViewport();
  await learned.press('Home');
  await expect(dueGoal).toBeFocused();
  const first=page.locator('[data-ll-level-card="1"]');
  const badge=first.locator('.ll-level-card-head [data-ll-level-filter="due"]');
  const panel=page.locator('#'+await badge.getAttribute('aria-controls'));
  await expect(panel).toBeHidden();
  await badge.focus();
  await page.keyboard.press('Enter');
  await expect(badge).toHaveAttribute('aria-expanded','true');
  await expect(panel.getByText(labels.dueHelp)).toBeVisible();
  await expect(panel.getByText('Words this round · 12')).toBeVisible();
  await page.keyboard.press('Tab');
  const launch=panel.getByRole('button',{name:'Practice · Due for review · Level 1'});
  await expect(launch).toBeFocused();
  await expect(launch.locator('.ll-level-mode-icon svg path').first()).toBeVisible();
  expect(await panel.evaluate(el=>el.getBoundingClientRect().right<=window.innerWidth)).toBe(true);
  await badge.focus();
  await page.keyboard.press('Space');
  await expect(panel).toBeHidden();
  expect(requests.filter(request=>request.operation==='launch')).toHaveLength(0);

  await dueGoal.click();
  await expect.poll(()=>requests.filter(r=>r.operation==='launch').map(r=>[r.level,r.launch_mode,r.goal_reason,r.goal_day]))
    .toEqual([['0','review','due',day]]);
  await expect(page.getByText(labels.launchError)).toBeVisible();
});

test('desktop and phone each show one level per row and keep mode icons, statuses and native details accessible',async({page})=>{
  await page.setViewportSize({width:1240,height:850});
  await page.emulateMedia({reducedMotion:'reduce'});
  const customSvg='<svg viewBox="0 0 16 16" fill="#3175af"><circle cx="8" cy="8" r="6"/></svg>';
  await mount(page,{signed:true,modeUi:{learning:{svg:customSvg},practice:{icon:'❓'}}});
  const rows=page.locator('[data-ll-level-card]');
  const first=rows.first();
  await expect(first.locator('[data-ll-level-action="practice"]')).toBeVisible();
  const learn=first.locator('[data-ll-level-action="learn"]');
  await expect(learn).toHaveCSS('background-color',await paletteColor(learn,'--ll-wp-pill-slate'));
  await expect(learn).toHaveCSS('color',await paletteColor(learn,'--ll-wp-text'));
  await learn.hover();
  await expect(learn).toHaveCSS('background-color',await paletteColor(learn,'--ll-wp-pill-slate'));
  await expect(learn).toHaveCSS('border-top-color',await paletteColor(learn,'--ll-wp-pill-slate-text'));
  await expect(first.locator('[data-ll-level-action="learn"] .ll-level-mode-icon svg')).toHaveCSS('fill','rgb(49, 117, 175)');
  await expect(first.locator('[data-ll-level-action="practice"] .ll-level-mode-icon')).toHaveAttribute('data-emoji','❓');
  await expect(first.locator('.ll-level-nudge,.is-suggested')).toHaveCount(0);
  await expect(page.getByText('Recommended level',{exact:true})).toHaveCount(0);
  const badges=first.locator('.ll-level-card-head .ll-level-badge');
  await expect(badges).toHaveCount(3);
  await page.addStyleTag({content:'.ll-wordset-page {--ll-wp-main-shell-max-width:860px;--ll-wordset-grid-right-offset:13px!important;}'});
  for(const width of [1240,390,320]) {
    await page.setViewportSize({width,height:820});
    const upper=await rows.nth(0).boundingBox(), lower=await rows.nth(1).boundingBox();
    expect(upper.x).toBe(lower.x);
    expect(upper.width).toBe(lower.width);
    expect(lower.y-upper.y-upper.height).toBeGreaterThanOrEqual(16);
    await expect(first).toHaveCSS('border-top-width','2px');
    expect(upper.x+upper.width).toBeLessThanOrEqual(width);
    const search=await page.getByRole('searchbox').boundingBox();
    expect(Math.abs(upper.x-search.x)).toBeLessThanOrEqual(1);
    expect(Math.abs(upper.x+upper.width-search.x-search.width)).toBeLessThanOrEqual(1);
    const bar=first.locator('.ll-wordset-card__progress-track');
    const track=await bar.boundingBox();
    const detailToggle=await first.getByLabel('Level details · Level 1',{exact:true}).boundingBox();
    const segments=bar.locator('.ll-wordset-card__progress-segment');
    await expect(segments).toHaveCount(3);
    await expect(bar.locator('.ll-wordset-card__progress-icon:visible')).toHaveCount(3);
    expect(track.width).toBeGreaterThan(upper.width*.84);
    const a=await first.locator('.ll-level-activity').nth(0).boundingBox(), b=await first.locator('.ll-level-activity').nth(1).boundingBox();
    expect(track.y).toBeGreaterThanOrEqual(Math.max(a.y+a.height,b.y+b.height));
    expect(track.y+track.height).toBeLessThanOrEqual(detailToggle.y);
    if(width===1240) expect(a.y).toBe(b.y);
    else expect(a.y+a.height).toBeLessThanOrEqual(b.y);
    const single=await rows.nth(1).locator('.ll-level-activity').boundingBox();
    expect(single.width).toBeLessThanOrEqual(352);
  }
  const details=first.getByLabel('Level details · Level 1',{exact:true});
  const chevron=details.locator('.ll-level-glyph--chevron');
  await expect(chevron).toBeVisible();
  await page.mouse.move(0,0);
  await expect(chevron).toHaveCSS('color',await paletteColor(details,'--ll-wp-muted'));
  await expect(chevron).toHaveCSS('background-color',await paletteColor(details,'--ll-wp-bg'));
  await details.hover();
  await expect(chevron).toHaveCSS('border-top-color',await paletteColor(details,'--ll-wp-border'));
  await expect(chevron).toHaveCSS('color',await paletteColor(details,'--ll-wp-text'));
  await expect(chevron).toHaveCSS('background-color',await paletteColor(details,'--ll-wp-border'));
  await page.mouse.move(0,0);
  await page.keyboard.press('ArrowRight');
  await details.focus();
  await expect(details).toHaveCSS('outline-color',await paletteColor(details,'--ll-wp-muted'));
  await expect(details).toHaveCSS('outline-style','solid');
  await expect(chevron).toHaveCSS('border-top-color',await paletteColor(details,'--ll-wp-border'));
  const tail=async()=>first.evaluate(node=>node.getBoundingClientRect().bottom-node.querySelector('.ll-level-details-toggle').getBoundingClientRect().bottom);
  expect(await tail()).toBeLessThan(20);
  await expect(chevron).toHaveCSS('transform','none');
  const title=first.getByRole('button',{name:'Browse lessons · Level 1'});
  await title.hover();
  await expect(title).toHaveCSS('border-top-color','rgba(0, 0, 0, 0)');
  await expect(title.locator('svg')).toHaveCount(0);
  await details.focus();
  await page.keyboard.press('Enter');
  const moving = () => first.evaluate(card => card.querySelector('.ll-level-details').getAnimations({subtree:true})
    .filter(animation => animation.playState === 'running' || animation.pending).length);
  expect(await moving()).toBe(0);
  await expect(chevron).toHaveCSS('transform','matrix(-1, 0, 0, -1, 0, 0)');
  expect(await tail()).toBeLessThan(20);
  await expect(first.getByRole('spinbutton',{name:labels.interval, exact:true})).toBeVisible();
  const detail=first.locator('.ll-level-detail-panel');
  for (const [status,name,count] of [['mastered',labels.mastered,3],['studied',labels.working,2],['new',labels.unseen,5],
    ['older',labels.dueLabel,2],['hard',labels.hard,1],['starred',labels.starred,3]]) {
    const row=detail.locator('.ll-level-fact').filter({has:page.getByText(name,{exact:true})});
    await expect(row.locator('dt')).toHaveText(name);
    const badge=row.locator('dd.ll-level-stat-value.ll-level-metric-'+status);
    await expect(badge).toHaveText(String(count));
    await expect(badge.locator('.ll-level-status-icon')).toBeVisible();
    await expect(row.locator('button,a,summary,[role="button"],[aria-expanded],[tabindex]')).toHaveCount(0);
  }
  await expect(detail.locator('[data-ll-level-filter],.ll-level-filter-panel')).toHaveCount(0);
  await expect(rows.nth(1).locator('.ll-level-detail-panel .ll-level-metric-older')).toHaveText('0');
  await page.keyboard.press('Space');
  expect(await moving()).toBe(0);
  await expect(first.getByRole('spinbutton',{name:labels.interval, exact:true})).toBeHidden();
  await details.click();
  await first.getByRole('button',{name:'See all lessons · Level 1'}).click();
  await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','level');
  await expect(page.locator('.ll-wordset-card[data-cat-id="15"]')).toBeHidden();
});

test('progress disclosures show the tooltip counts on levels and lessons, and glyphs only where they fit',async({page})=>{
  const stats={total:100,mastered:1,working:3,new:96,days:30,next_category_id:1};
  const catalog=categories.map(cat=>({...cat,count:100,mastered_words:1,studied_words:4,new_words:96}));
  await page.setViewportSize({width:360,height:800});
  await mount(page,{signed:true,summary:{levels:{1:stats}},categories:catalog,initialCards:0});
  const level=page.locator('[data-ll-level-card="1"]');
  const progress=level.locator('details.ll-wordset-card__progress');
  const summary=progress.locator('summary');
  const icon=status=>progress.locator('.ll-wordset-card__progress-segment--'+status+' .ll-wordset-card__progress-icon');
  const checkLegend=async target=>{
    const keys=target.locator('.ll-wordset-card__progress-key');
    await expect(keys).toHaveText(['1 Learned','3 In progress','96 New']);
    expect((await keys.allTextContents()).join(', ')).toBe(await target.locator('summary').getAttribute('title'));
  };
  await expect(summary).toHaveAccessibleName('1 Learned, 3 In progress, 96 New');
  await expect(icon('mastered')).toBeHidden();
  await expect(icon('studied')).toBeHidden();
  await expect(icon('new')).toBeVisible();
  await expect(progress.locator('.ll-wordset-card__progress-segment--studied')).toBeVisible();
  await summary.press('Space');
  await expect(progress).toHaveJSProperty('open',true);
  await checkLegend(progress);
  await expect(level.locator('.ll-level-details')).toHaveJSProperty('open',false);
  await page.setViewportSize({width:1240,height:820});
  await expect(icon('studied')).toBeVisible();
  stats.working=2;
  stats.new=97;
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(summary).toHaveAttribute('title','1 Learned, 2 In progress, 97 New');
  await expect(progress).toHaveJSProperty('open',true);
  await expect(summary).toBeFocused();
  await summary.press('Enter');
  await expect(progress).toHaveJSProperty('open',false);
  await level.getByRole('button',{name:'Browse lessons · Level 1'}).click();
  const lesson=page.locator('[data-cat-id="1"].ll-wordset-card details.ll-wordset-card__progress');
  await lesson.locator('.ll-wordset-card__progress-track').click();
  await expect(lesson).toHaveJSProperty('open',true);
  await checkLegend(lesson);
  await expect(page).toHaveURL(base+'/');
  await lesson.locator('summary').click();
  await expect(lesson).toHaveJSProperty('open',false);
});

test('lesson thumbnail decoding and progress hydration reserve their final dimensions',async({page})=>{
  const catalog=categories.map(cat=>cat.id===4 || cat.id===5 ? {
    ...cat,aspect_bucket:'ratio:16:9',preview_requires_images:true,
    has_images:cat.id===4,preview_deferred:cat.id===5,
    preview:cat.id===4 ? [{type:'image',url:'/lesson-image.svg'}] : []
  } : cat);
  let finishSummary, finishImage;
  const pauseSummary=new Promise(resolve=>{finishSummary=resolve;});
  await page.setViewportSize({width:390,height:830});
  await mount(page,{signed:true,initialCards:0,categories:catalog,pauseSummary});
  const bar=page.locator('[data-ll-level-card="1"] .ll-wordset-card__progress');
  const track=bar.locator('.ll-wordset-card__progress-track');
  const animation=element=>element.evaluate(el=>getComputedStyle(el,'::after').animationName);
  await expect(bar).toHaveJSProperty('inert',true);
  await expect(track).toHaveCSS('background-color','rgb(238, 229, 215)');
  expect(await animation(track)).toBe('ll-wordset-skeleton-shimmer');
  const initial=await bar.boundingBox();
  await page.emulateMedia({reducedMotion:'reduce'});
  expect(await animation(track)).toBe('none');
  finishSummary();
  await expect(bar).toHaveJSProperty('inert',false);
  const ready=await bar.boundingBox();
  expect(ready.height).toBe(initial.height);
  expect(ready.width).toBe(initial.width);
  await page.emulateMedia({reducedMotion:'no-preference'});
  const pauseImage=new Promise(resolve=>{finishImage=resolve;});
  await page.route(base+'/lesson-image.svg',async route=>{
    await pauseImage;
    await route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="320" height="180"/>'});
  });
  await page.getByRole('button',{name:'Browse lessons · Level 1'}).click();
  const card=page.locator('.ll-wordset-card[data-cat-id="4"]');
  const photo=card.locator('.ll-wordset-preview-item--image');
  const deferredPhoto=page.locator('.ll-wordset-card[data-cat-id="5"] .ll-wordset-preview-item--lazy-skeleton').first();
  await photo.scrollIntoViewIfNeeded();
  await expect(photo).toHaveClass(/ll-image-load-pending/);
  expect(await animation(photo)).toBe('ll-wordset-skeleton-shimmer');
  await expect(deferredPhoto).toHaveCSS('animation-name','ll-wordset-skeleton-shimmer');
  const beforePhoto=await photo.boundingBox();
  const beforeModes=await card.locator('.ll-wordset-card__quiz-actions').boundingBox();
  const reserved=await deferredPhoto.boundingBox();
  expect(beforePhoto.width/beforePhoto.height).toBeCloseTo(16/9,2);
  expect(reserved.width/reserved.height).toBeCloseTo(16/9,2);
  await page.emulateMedia({reducedMotion:'reduce'});
  expect(await animation(photo)).toBe('none');
  await expect(deferredPhoto).toHaveCSS('animation-name','none');
  finishImage();
  await expect(photo).toHaveClass(/ll-image-loaded/);
  expect(await photo.boundingBox()).toEqual(beforePhoto);
  expect(await card.locator('.ll-wordset-card__quiz-actions').boundingBox()).toEqual(beforeModes);
});

test('a level opens and closes progressively and reverses from its current height',async({page})=>{
  await page.setViewportSize({width:390,height:800});
  await page.emulateMedia({reducedMotion:'no-preference'});
  await mount(page);
  const card=page.locator('[data-ll-level-card="1"]');
  const trace=await card.evaluate(async node=>{
    const summary=node.querySelector('.ll-level-details-toggle');
    const arrow=summary.querySelector('.ll-level-glyph--chevron');
    const height=()=>node.getBoundingClientRect().height;
    async function toggle(reverseBelow=0) {
      const heights=[height()];
      let steadyFrames=0;
      let reversal=null;
      let rotated=false;
      const deadline=performance.now()+2500;
      summary.click();
      while(steadyFrames<5 && performance.now()<deadline) {
        await new Promise(resolve=>requestAnimationFrame(resolve));
        const current=height();
        const transform=getComputedStyle(arrow).transform;
        if(transform!=='none' && Math.abs(new DOMMatrixReadOnly(transform).b)>.05) rotated=true;
        steadyFrames=Math.abs(current-heights.at(-1))<0.1 ? steadyFrames+1 : 0;
        heights.push(current);
        if(reverseBelow && !reversal && current<reverseBelow) {
          summary.click();
          reversal={before:current,after:height()};
          steadyFrames=0;
        }
      }
      return {heights,reversal,rotated};
    }
    const opening=await toggle();
    const collapsed=opening.heights[0], expanded=opening.heights.at(-1);
    const interrupted=await toggle(collapsed+(expanded-collapsed)*.75);
    const closing=await toggle();
    return {opening,closing,interrupted,collapsed,expanded};
  });
  const {opening,closing,interrupted,collapsed,expanded}=trace;
  expect(expanded-collapsed).toBeGreaterThan(50);
  const transitional=height=>height>collapsed+1 && height<expanded-1;
  expect(opening.heights.some(transitional)).toBe(true);
  expect(closing.heights.some(transitional)).toBe(true);
  expect(opening.rotated).toBe(true);
  expect(closing.rotated).toBe(true);
  expect(interrupted.reversal).not.toBeNull();
  expect(transitional(interrupted.reversal.before)).toBe(true);
  expect(Math.abs(interrupted.reversal.before-interrupted.reversal.after)).toBeLessThan(2);
  expect(interrupted.heights.at(-1)).toBeCloseTo(expanded,0);
  expect(closing.heights.at(-1)).toBeCloseTo(collapsed,0);
  await expect(card.getByRole('region',{name:'Quiz modes'})).toBeHidden();
  await expect(card.locator('.ll-level-details')).not.toHaveAttribute('open');
});

test('scrolling during level expansion follows the gesture without anchoring to the moving arrow',async({page})=>{
  await page.setViewportSize({width:390,height:720});
  await page.emulateMedia({reducedMotion:'no-preference'});
  const manyLevels=categories.map(({id:level})=>({level,categoryIds:[level],contentIds:[],nextId:level}));
  const progress={total:10,mastered:3,working:2,new:5,next_category_id:4};
  await mount(page,{signed:true,sparse:true,groups:manyLevels,summary:{levels:{
    4:progress, 7:{...progress,mastered:10,working:0,new:0,next_category_id:0}
  }}});
  await expect(page.locator('[data-ll-level-card="7"]')).toHaveClass(/is-complete/);
  for (const level of [4,7]) {
    const card=page.locator('[data-ll-level-card="'+level+'"]');
    const toggle=card.locator('.ll-level-details-toggle');
    const initialScroll=await toggle.evaluate(node=>{
      window.scrollTo({top:window.scrollY+node.getBoundingClientRect().top-40,behavior:'instant'});
      node.focus({preventScroll:true});
      return window.scrollY;
    });
    await page.mouse.move(180,240);
    await toggle.evaluate(node=>{
      node.click();
      // Leave plenty of time to send the wheel event while the disclosure is moving.
      node.parentElement.querySelector('.ll-level-detail-body').getAnimations()[0].playbackRate=.25;
    });
    await card.locator('.ll-level-detail-body.is-animating').waitFor();
    await page.mouse.wheel(0,250);
    await expect(card.locator('.ll-level-detail-body.is-animating')).toHaveCount(0);
    await expect(toggle).toHaveAttribute('aria-expanded','true');
    await expect(toggle).toBeFocused();
    expect(Math.abs(await page.evaluate(()=>window.scrollY)-initialScroll-250)).toBeLessThanOrEqual(2);
  }
});

test('a progress refresh arriving during expansion preserves the open level and keyboard focus',async({page})=>{
  const stats={total:10,mastered:3,working:2,new:5,days:30,due:0,next_category_id:1};
  await mount(page,{signed:true,summary:{levels:{1:stats}}});
  const card=page.locator('[data-ll-level-card="1"]');
  const toggle=card.getByLabel('Level details · Level 1',{exact:true});
  const learned=card.locator('.ll-level-detail-panel dd.ll-level-metric-mastered');
  await expect(learned).toHaveText('3');
  let received;
  const pending=new Promise(resolve=>{received=resolve;});
  await page.route(base+'/ajax',route=>received(route),{times:1});
  stats.mastered=4;
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  const refresh=await pending;
  await toggle.press('Enter');
  await refresh.fallback();
  await expect(learned).toHaveText('4');
  await expect(card.getByRole('region',{name:'Quiz modes'})).toBeVisible();
  await expect(toggle).toBeFocused();
});

test('finishing the last suggested Practice leaves lesson browsing and deliberate replay available',async({page})=>{
  const stats={total:3,studied:3,mastered:0,working:3,new:0,days:30,
    next_category_id:0,practice_category_id:1,modes:['practice']};
  const untracked={total:0,studied:0,mastered:0,working:0,new:0,days:30,next_category_id:0,practice_category_id:0};
  await mount(page,{signed:true,summary:{levels:{1:stats,2:untracked}}});
  const card=page.locator('[data-ll-level-card="1"]');
  await expect(card.locator('[data-ll-level-action="practice"]')).toBeVisible();

  stats.practice_category_id=0;
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(card.locator('.ll-level-activity')).toHaveCount(0);
  await expect(card.getByRole('button',{name:'Browse lessons · Level 1',exact:true})).toBeVisible();
  await card.getByLabel('Level details · Level 1',{exact:true}).click();
  const quizzes=card.getByRole('region',{name:'Quiz modes'});
  await expect(quizzes.getByRole('button',{name:'Practice: Level 1',exact:true})).toBeVisible();
  const other=page.locator('[data-ll-level-card="2"]');
  // A signed-in level with no personalized Learn recommendation falls back to Practice.
  await expect(other.locator('[data-ll-level-action="learn"]')).toHaveCount(0);
  await expect(other.locator('[data-ll-level-action="practice"]')).toBeVisible();
  Object.assign(untracked, {total:1,new:1,has_study_today:true});
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(other.locator('.ll-level-activity')).toHaveCount(0);
  await expect(other.getByRole('button',{name:'Browse lessons · Level 2',exact:true})).toBeVisible();
});

test('ages 5–9 launch Hard Words directly and browse lessons by picture', async ({page}) => {
  await instrumentQuiz(page);
  await page.setViewportSize({width:320, height:700});
  await page.addInitScript(() => {
    history.replaceState({llWordsetCurriculum:{wordset:77, view:'search', query:'Lesson 1'}}, '');
  });
  const stats = {total:10, mastered:2, working:4, new:4, hard:1, starred:2, due:2, days:30,
    next_category_id:1, learn_word_count:3, practice_category_id:2,
    practice_activity:{category_ids:[2,3], word_count:4, focus:'working', label:'2 words in progress'},
    modes:['learning','practice','listening','gender','self-check']};
  const plan = {category_ids:[2], session_word_ids:[2002], word_category_ids:{2002:2}};
  const catalog = categories.map(cat => ({...cat, mastered_words:6, studied_words:8, new_words:2}));
  const requests = await mount(page, {signed:true, middle:true, progressMini:true, categories:catalog, initialCards:0, previews:{1:['/thumbnail.svg'], 2:['/thumbnail.svg']},
    successful:true, plan, summary:{due:2, levels:{1:stats},
    review:dailyReview(goal('due',2), goal('starred',2), goal('gender',2), goal('hard',1), goal('working',4))}});

  const level = page.locator('[data-ll-level-card="1"]');
  await expect(level.getByRole('heading', {name:'Level 1'})).toBeVisible();
  await expect(page.getByRole('searchbox')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-mini-root]')).toBeVisible();
  const meter = level.getByRole('meter', {name:'Progress'});
  await expect(meter).toHaveAttribute('aria-valuetext', '1 of 5 stars');
  await expect(meter.locator('.ll-wordset-card__progress-star')).toHaveCount(5);
  await expect(meter.locator('.is-earned')).toHaveCount(1);
  await expect(level.locator('.ll-wordset-card__progress-track')).toHaveCount(0);
  await expect(dailyTile(page, 'hard')).toBeVisible();
  await expect(dailyTile(page, 'working')).toBeVisible();
  await expect(dailyBoard(page).locator('[data-ll-daily-goal="due"], [data-ll-daily-goal="starred"], [data-ll-daily-goal="gender"]')).toHaveCount(0);
  for (const [action, label, count] of [['learn', 'Learn', '3'], ['practice', 'Practice', '4']]) {
    const activity = level.locator('[data-ll-level-action="' + action + '"]');
    await expect(activity).toHaveAccessibleName(new RegExp(label + '.*\\b' + count + '\\b'));
    await expect(activity).not.toHaveAccessibleName(/Lesson [12]/);
    await expect(activity).not.toContainText(/Lesson [12]/);
    await expect(activity.locator('.ll-level-mode-caption')).toHaveText(label);
    await expect(activity.locator('.ll-level-action-name')).toHaveText(count);
    await expect(activity.locator('.ll-level-action-focus')).toHaveCount(0);
    await expect(activity).not.toContainText(/words in progress/i);
    await expect(activity.locator('.ll-level-thumbs img').first()).toBeVisible();
  }
  const hard = level.locator('[data-ll-level-filter="hard"]');
  await expect(hard).toHaveText('1');
  await expect(hard).toHaveAccessibleName('Practice · Hard · 1 · Level 1');
  await expect(hard.locator('.ll-level-glyph--chevron')).toHaveCount(0);
  await expect(hard).not.toHaveAttribute('aria-expanded');
  await expect(hard).not.toHaveAttribute('aria-controls');
  expect((await hard.locator('.ll-level-badge').boundingBox()).height).toBeGreaterThanOrEqual(36);
  await expect(level.locator('[data-ll-level-filter="due"], [data-ll-level-filter="starred"]')).toHaveCount(0);
  await hard.click();
  await expect.poll(() => page.evaluate(() => window.launchedQuizzes.length)).toBe(1);
  expect(requests.filter(req => req.operation === 'launch').map(req => [req.level, req.launch_mode])).toEqual([['1', 'hard']]);
  expect(await page.evaluate(() => window.launchedQuizzes[0])).toMatchObject({mode:'practice', scope:1, ownership:{2:[2002]}});
  await expect(level.locator('.ll-level-filter-panel')).toHaveCount(0);
  await page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
  await level.getByLabel('Lessons in this level · Level 1', {exact:true}).click();
  const modes = level.getByRole('region', {name:'Quiz modes'}).getByRole('button');
  await expect(modes).toHaveText(['Learn', 'Practice', 'Listen']);
  await expect(modes.first()).toHaveCSS('min-block-size', '56px');
  await expect(page.locator('[data-ll-wordset-page]')).toHaveCSS('background-color', 'rgb(215, 237, 255)');
  await expect(level.locator('.ll-level-detail-header, .ll-level-facts, .ll-level-interval')).toHaveCount(0);
  const preview = level.locator('[data-ll-level-preview-category="1"]');
  await expect(preview.getByRole('heading', {name:'Lesson 1'})).toHaveClass('screen-reader-text');
  await expect(preview.getByRole('meter', {name:'Progress'})).toHaveAttribute('aria-valuetext', '3 of 5 stars');
  await expect(preview.locator('.ll-wordset-card__progress-track')).toHaveCount(0);
  const photo = preview.getByRole('link', {name:'Lesson 1'});
  await expect(photo).toHaveAttribute('href', '/lesson/1');
  await expect(photo.locator('img')).toBeVisible();
  await level.getByRole('button', {name:'See all lessons · Level 1'}).click();
  await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view', 'level');
  const grid = page.locator('[data-ll-wordset-main-grid]');
  await expect(grid.getByRole('meter', {name:'Progress'}).first().locator('.is-earned')).toHaveCount(3);
  await expect(grid.locator('.ll-wordset-card__progress-track')).toHaveCount(0);
  await expect(page.getByRole('searchbox')).toHaveCount(0);
});

test('ages 5–9 see level stars during loading, after listening and at completion', async ({page}) => {
  let resume;
  const holdSummary = new Promise(resolve => { resume = resolve; });
  const summary = {levels:{
    1:{total:10, mastered:0, working:0, new:10, last_studied_at:'2026-11-30 12:00:00'},
    2:{total:10, mastered:10, working:0, new:0}
  }};
  const first = page.locator('[data-ll-level-card="1"]').getByRole('meter');
  const second = page.locator('[data-ll-level-card="2"]');
  try {
    await mount(page, {signed:true, middle:true, holdSummary, completedLevels:{2:true}, summary});
    await expect(first).toHaveAttribute('aria-busy', 'true');
    await expect(second.getByRole('meter')).toHaveAttribute('aria-valuenow', '5');
    await expect(page.locator('.ll-wordset-card__progress-track')).toHaveCount(0);
  } finally { resume(); }
  await expect(first).not.toHaveAttribute('aria-busy', 'true');
  await expect(first).toHaveAttribute('aria-valuenow', '1');
  await expect(second.locator('.ll-level-complete-trigger')).toBeVisible();
  await expect(second.getByRole('meter').locator('.is-earned')).toHaveCount(5);
});

test('complete and unfinished curricula expose actions without singling out a level or activity',async({page})=>{
  const complete={total:10,mastered:10,working:0,new:0,studied:10,due:2,practice_category_id:2,due_category_id:2,days:90};
  await mount(page,{signed:true,summary:{due:2,review:dailyReview(goal('due',2)),levels:{1:complete,2:{...complete,due:0,practice_category_id:15}}}});
  await expect(page.locator('.is-suggested,.is-current')).toHaveCount(0);
  await expectDailyCount(dailyTile(page),0,2);
  await expect(page.locator('.ll-level-complete-trigger').filter({visible:true})).toHaveCount(2);
  const nextPage=await page.context().newPage();
  const active={...complete,total:20,mastered:12,working:4,new:4,due:0,next_category_id:1};
  await mount(nextPage,{signed:true,summary:{due:0,levels:{1:active,2:{...complete,practice_category_id:15,due_category_id:15}}}});
  await expect(nextPage.locator('[data-ll-level-card="1"] [data-ll-level-action="learn"]')).toBeVisible();
  await expect(nextPage.locator('.is-suggested,.is-current')).toHaveCount(0);
  await nextPage.close();
});

async function instrumentQuiz(page) {
  await page.addInitScript(()=>{
    window.llToolsFlashcardsData={};
    window.launchedQuizzes=[];
    window.initFlashcardWidget=(categories,mode)=>{
      const data=window.llToolsFlashcardsData;
      window.launchedQuizzes.push({mode,categories,scope:data.lastLaunchPlan.details.curriculum_level,ownership:data.sessionWordIdsByCategoryId});
    };
  });
}
async function showResults(page,mode) {
  await page.evaluate(mode=>window.jQuery(document).trigger('lltools:flashcard-results-shown',[{mode}]),mode);
}

for (const [source, action] of [['level', 'learn'], ['level', 'practice'], ['daily', 'learn'], ['daily', 'working']]) {
  test(source + ' ' + action + ' waits for the deferred loader when exact words arrive first', async ({page}) => {
    await instrumentQuiz(page);
    const daily = source === 'daily';
    const ids = [1001, 1002, 1003, 1004, 1005];
    const plan = {category_ids: [1], session_word_ids: ids, word_category_ids: Object.fromEntries(ids.map(id => [id, 1]))};
    const summary = daily ? {review: dailyReview(goal(action, ids.length)), levels: {}} : undefined;
    let release;
    const deferredQuizLoader = new Promise(resolve => { release = resolve; });
    const requests = await mount(page, {signed: true, successful: true, exactLearn: true, plan, summary, deferredQuizLoader});
    const reads = () => requests.filter(request => request.action === 'll_get_words_by_category');
    try {
      const button = daily ? dailyTile(page, action) : page.locator('[data-ll-level-card="1"] [data-ll-level-action="' + action + '"]');
      await button.click();
      await expect.poll(() => reads().length).toBe(1);
      await page.waitForFunction(() => window.jQuery.active === 0);
      expect(await page.evaluate(() => typeof window.FlashcardLoader)).toBe('undefined');
      expect(await page.locator('#ll-tools-flashcard-quiz-popup').getAttribute('aria-busy')).toBe('true');
      expect(await page.evaluate(() => window.launchedQuizzes)).toEqual([]);
    } finally {
      release();
    }
    await expect.poll(() => page.evaluate(() => window.launchedQuizzes)).toMatchObject([{
      mode: action === 'learn' ? 'learning' : 'practice', scope: daily ? 0 : 1, ownership: {1: ids}
    }]);
    expect(reads()).toHaveLength(1);
  });
}

test('reopening a daily goal while the loader is pending reuses its words and starts only the latest attempt', async ({page}) => {
  await instrumentQuiz(page);
  let release;
  const deferredQuizLoader = new Promise(resolve => { release = resolve; });
  const requests = await mount(page, {signed: true, successful: true, deferredQuizLoader});
  const reads = () => requests.filter(request => request.action === 'll_get_words_by_category');
  try {
    await dailyTile(page).click();
    await expect.poll(() => reads().length).toBe(1);
    await page.waitForFunction(() => window.jQuery.active === 0);
    await page.keyboard.press('Escape');
    await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
    await dailyTile(page).click();
    await expect.poll(() => requests.filter(request => request.operation === 'launch').length).toBe(2);
    await page.waitForFunction(() => window.jQuery.active === 0);
    expect(await page.evaluate(() => window.launchedQuizzes)).toEqual([]);
  } finally {
    release();
  }
  await expect.poll(() => page.evaluate(() => window.launchedQuizzes)).toMatchObject([{
    mode: 'practice', scope: 0, ownership: {2: [2002]}
  }]);
  expect(reads()).toHaveLength(1);
});

test('only the suggested learned Practice carries its rotation turn into quiz results', async ({page})=>{
  await instrumentQuiz(page);
  const plan={category_ids:[2],session_word_ids:[2002,2003],word_category_ids:{2002:2,2003:2},
    rotation_turn:'signed-practice-turn'};
  const summary={levels:{1:{total:2,mastered:2,working:0,new:0,practice_category_id:2,modes:['practice'],
    practice_activity:{category_ids:[2],word_count:2,focus:'mastered'}}}};
  await mount(page,{signed:true,successful:true,plan,summary});
  const level=page.locator('[data-ll-level-card="1"]');
  await level.locator('[data-ll-level-action="practice"]').click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  const currentTurn=()=>page.evaluate(()=>window.llToolsFlashcardsData.lastLaunchPlan.details.level_rotation_turn);
  expect(await currentTurn()).toBe(plan.rotation_turn);
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:flashcard-closed'));
  await level.locator('.ll-level-details-toggle').click();
  await level.locator('[data-ll-level-quiz-mode="practice"]').click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(2);
  expect(await currentTurn()).toBeUndefined();
});

for (const source of ['daily','level']) {
test('the '+source+' Gender goal opens the staged quiz with its exact targets',async({page})=>{
  await instrumentQuiz(page);
  const catalog=categories.map(cat=>({...cat,gender_supported:cat.id===2}));
  const wordIds=[2002,2003,2004,2005];
  const chunk={category_ids:[2],word_ids:wordIds,details:{gender_level:2,gender_auto_continue:true}};
  const plan={mode:'gender',category_ids:[2],session_word_ids:wordIds,word_category_ids:Object.fromEntries(wordIds.map(id=>[id,2]))};
  const bounded={...chunk,mode:'gender',chunks:[chunk],chunk_count:1,matched_count:4,planned_count:4,truncated:false};
  const mockGenderLabel='Cinsiyet';
  const requests=await mount(page,{signed:true,successful:true,categories:catalog,plan,bounded,
    modeUi:{gender:{svg:fs.readFileSync(path.join(root,'media/gender-symbol.svg'),'utf8')}},
    modeLabels:{...quizModes,gender:mockGenderLabel},summary:{due:0,review:dailyReview(goal('gender',4)),
      levels:{1:{total:4,mastered:4,practice_category_id:2,practice_activity:{mode:'gender',category_ids:[2],word_count:4}}}}});
  const button=source==='daily' ? dailyTile(page,'gender') :
    page.locator('[data-ll-level-card="1"] [data-ll-level-action="gender"]');
  if (source==='daily') {
    await expect(button).toHaveCSS('background-color',await paletteColor(button,'--ll-wp-card'));
    await expect(button).toHaveCSS('border-top-color',await paletteColor(button,'--ll-wp-border'));
  } else {
    await expect(button.locator('.ll-level-mode-caption')).toHaveText(mockGenderLabel);
    await expect(button.locator('.ll-level-action-name')).toHaveText('4 words');
    await expect(button).toHaveAccessibleName(mockGenderLabel+' · 4 words');
  }
  await expect(button.locator('svg').first()).toBeVisible();
  await expect(button).toContainText(mockGenderLabel);
  await button.click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  expect(await page.evaluate(()=>window.launchedQuizzes[0])).toMatchObject({mode:'gender',scope:source==='daily' ? 0 : 1,ownership:{2:wordIds}});
  expect(await page.evaluate(()=>window.llToolsFlashcardsData.genderSessionPlan)).toMatchObject({level:2,word_ids:wordIds});
  expect(requests.filter(req=>req.operation==='launch').map(req=>[req.level,req.launch_mode,req.goal_reason,req.goal_day]))
    .toEqual([source==='daily' ? ['0','review','gender',day] : ['1','suggest_gender',undefined,undefined]]);
});
}

async function openSuggestedGameWithSlowNavigation(page) {
  await mount(page,{signed:true,games:{'space-shooter':{label:'Space Shooter',icon:'<svg></svg>'}},summary:{
    levels:{1:{total:12,mastered:12,practice_category_id:2,
      practice_activity:{mode:'game',game_slug:'space-shooter',category_ids:[2],word_count:12}}}}});
  const game=page.locator('[data-ll-level-card="1"] [data-ll-level-action="game"]');
  await expect(game).toContainText('Space Shooter');
  await expect(game).toHaveCSS('background-color',await paletteColor(game,'--ll-wp-bg-accent'));
  let openingFrame;
  await page.exposeFunction('recordOpeningFrame',frame=>{openingFrame=frame;});
  // Playwright locator assertions wait for navigation. Observe the outgoing document's paint instead.
  await page.evaluate(()=>window.addEventListener('click',()=>{
    requestAnimationFrame(()=>{
      const dialog=document.elementFromPoint(innerWidth/2,innerHeight/2)?.closest('dialog[open],[role="dialog"]');
      const cancel=dialog?.querySelector('[data-ll-level-game-cancel]')?.getBoundingClientRect();
      window.recordOpeningFrame({label:dialog?.textContent || '',url:location.href,
        cancel:cancel && {x:cancel.left+cancel.width/2,y:cancel.top+cancel.height/2}});
    });
  },{once:true}));
  let receive;
  const request=new Promise(resolve=>{receive=resolve;});
  await page.route(base+'/games/',route=>receive(route),{times:1});
  await game.click({noWaitAfter:true});
  const route=await request;
  await expect.poll(()=>openingFrame,{timeout:3000}).toMatchObject({label:expect.stringContaining('Preparing game'),url:base+'/'});
  return {game,route,cancel:openingFrame.cancel};
}

test('a mastered level shows the game opening while navigation is pending and restores the card on Back',async({page})=>{
  const {game,route}=await openSuggestedGameWithSlowNavigation(page);
  await route.fulfill({contentType:'text/html',body:'<h1>Games</h1>'});
  await expect(page).toHaveURL(base+'/games/#ll_level_game=space-shooter&level=1&nonce=nonce&token=scope');
  await page.goBack();
  await expect(game).toBeVisible();
  await expect(page.getByRole('dialog')).toBeHidden();
  await game.click({trial:true});
});

test('canceling a slow level game navigation keeps the learner on the level card',async({page,hasTouch})=>{
  const {game,route,cancel}=await openSuggestedGameWithSlowNavigation(page);
  // A locator click waits for navigation to finish. Tap the actual Cancel control on the outgoing page.
  if (hasTouch) await page.touchscreen.tap(cancel.x,cancel.y);
  else await page.mouse.click(cancel.x,cancel.y);
  await route.fulfill({contentType:'text/html',body:'<h1>Games</h1>'});
  await expect(page).toHaveURL(base+'/');
  await expect(page.getByRole('dialog')).toBeHidden();
  await game.click({trial:true});
});

test('suggested Learn shows the total count and launches five exact targets across compatible lessons',async({page})=>{
  await instrumentQuiz(page);
  const plan={category_ids:[1,2],session_word_ids:[1002,1003,2002,2003,2004],
    word_category_ids:{1002:1,1003:1,2002:2,2003:2,2004:2},recommended_learn_minimum:5};
  const requests=await mount(page,{signed:true,successful:true,exactLearn:true,plan,summary:{levels:{1:{
    total:10,studied:8,next_category_id:1,learn_word_count:5,learn_word_count_label:'5 words',learn_padded:true
  }}}});
  const card=page.locator('[data-ll-level-card="1"]');
  const learn=card.getByRole('button',{name:'Learn · 5 words',exact:true});
  await expect(learn.locator('.ll-level-mode-caption')).toHaveText('Learn');
  await expect(learn.locator('.ll-level-action-focus')).toHaveCount(0);
  await expect(learn.locator('.ll-level-action-name')).toHaveText('5 words');
  await learn.click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  expect(await page.evaluate(()=>window.launchedQuizzes[0])).toMatchObject({mode:'learning',scope:1,ownership:{1:[1002,1003],2:[2002,2003,2004]}});
  expect(requests.filter(req=>req.operation==='launch').map(req=>req.launch_mode)).toEqual(['learn']);
  expect(requests.some(req=>req.action==='ll_user_study_selection_launch_plan')).toBe(false);
});

test('a small catalog lesson offers guests Practice in place of a short Learn suggestion',async({page})=>{
  const catalog = categories.map(category => category.id === 15 ? {...category,count:4} : category);
  await mount(page,{categories:catalog});
  const card=page.locator('[data-ll-level-card="2"]');
  await expect(card.getByRole('button',{name:'Practice · 4 words',exact:true})).toBeVisible();
  await expect(card.locator('[data-ll-level-action="learn"]')).toHaveCount(0);
});

test('a suggested Learn plan is rejected if its exact targets fall below five',async({page})=>{
  await instrumentQuiz(page);
  const plan={category_ids:[1],session_word_ids:[1002,1003,1004,1005],
    word_category_ids:{1002:1,1003:1,1004:1,1005:1},recommended_learn_minimum:5};
  await mount(page,{signed:true,successful:true,exactLearn:true,plan});
  const card=page.locator('[data-ll-level-card="1"]');
  await card.locator('[data-ll-level-action="learn"]').click();
  await expect(page.getByText(labels.launchError,{exact:true})).toBeAttached();
  expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
});

function setLearnBatches(options, chunks) {
  const ids = chunks.flatMap(chunk => chunk.word_ids);
  const matched = chunks.flatMap(chunk => chunk.target_word_ids).length;
  options.plan = {category_ids:chunks.flatMap(chunk => chunk.category_ids),session_word_ids:ids,
    word_category_ids:Object.fromEntries(chunks.flatMap(chunk => chunk.word_ids.map(id => [id,chunk.category_ids[0]])))};
  options.bounded = {...chunks[0],mode:'learning',chunks,chunk_count:chunks.length,matched_count:matched,
    planned_count:ids.length,expanded_count:ids.length-matched,truncated:false};
}

test('short daily Learn batches load familiar choices but count only the new words across batches and repeats', async ({page}) => {
  await instrumentQuiz(page);
  await page.addInitScript(() => {
    window.LLFlashcards = {Main:{async appendBoundedSelectionChunk() {
      if (window.failAppend) throw new Error('Simulated continuation failure');
    }}};
  });
  const first = {category_ids:[1],word_ids:[1001,1002,1003,1004],target_word_ids:[1001],compatibility_key:'no-image|audio->image'};
  const second = {category_ids:[2],word_ids:[2001,2002,2003],target_word_ids:[2001,2002],compatibility_key:'no-image|audio->text'};
  const options = {signed:true,successful:true,exactLearn:true,
    categories:categories.map(cat => cat.id === 2 ? {...cat,learning_option_type:'text_translation'} : cat),
    summary:{review:dailyReview(goal('learn',3)),levels:{
      1:{total:10,mastered:0,working:0,new:10,next_category_id:1,modes:['learning']}
    }}};
  setLearnBatches(options,[first,second]);
  options.plan.details = {daily_learn_correct:{1001:1,2002:2}};
  await mount(page,options);
  const learn = dailyTile(page,'learn');
  const close = () => page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
  const state = () => page.evaluate(() => {
    const data = window.llToolsFlashcardsData;
    return {launches:window.launchedQuizzes.length, active:data.sessionWordIds, targets:data.dailyLearnTargetWordIds,
      logical:data.logicalSessionWordIds, total:data.logicalSessionTotal, before:data.logicalSessionCompletedBefore,
      estimated:data.lastLaunchPlan?.estimated_results_total};
  });
  await learn.click();
  const initial = {launches:1, active:first.word_ids, targets:first.target_word_ids, logical:[1001,2001,2002], total:3, before:0, estimated:3};
  await expect.poll(state).toEqual(initial);
  const advance = fail => page.evaluate(async fail => {
    window.failAppend = fail;
    await window.llToolsFlashcardsData.boundedSessionContinuation();
  },fail);
  await expect(advance(true)).rejects.toThrow('bounded quiz continuation failed');
  expect(await state()).toEqual(initial);
  await advance(false);
  expect(await state()).toEqual({...initial,active:second.word_ids,targets:second.target_word_ids,before:1});
  expect(await page.evaluate(() => window.llToolsFlashcardsData.lastLaunchPlan.details.daily_learn_correct))
    .toEqual(options.plan.details.daily_learn_correct);

  setLearnBatches(options,[first]);
  options.summary.review = dailyReview(goal('learn',3,2));
  await close();
  await expectDailyCount(learn,2,3);
  await learn.click();
  const single = {...initial,launches:2,logical:[1001],total:1,estimated:1};
  await expect.poll(state).toEqual(single);
  await showResults(page,'learning');
  await page.locator('#ll-study-results-same-chunk').click();
  await expect.poll(state).toEqual({...single,launches:3});

  setLearnBatches(options,[{...first,target_word_ids:first.word_ids}]);
  await close();
  await page.locator('[data-ll-level-card="1"] [data-ll-level-action="learn"]').click();
  await expect.poll(() => page.evaluate(() => window.launchedQuizzes.length)).toBe(4);
  expect((await state()).targets).toBeUndefined();
});

for (const issue of ['unrelated lesson','more than four words','non-daily Learn','only one possible answer']) {
  test('short daily Learn expansion rejects ' + issue, async ({page}) => {
    await instrumentQuiz(page);
    const options = {signed:true,successful:true,exactLearn:true,summary:{review:dailyReview(goal('learn',1)),levels:{
      1:{total:10,mastered:0,working:0,new:10,next_category_id:1,modes:['learning']}
    }}};
    const batch = {category_ids:[1],word_ids:[1001,1002,1003,1004],target_word_ids:[1001],compatibility_key:'no-image|audio->image'};
    if (issue === 'more than four words') batch.word_ids.push(1005);
    if (issue === 'only one possible answer') batch.word_ids = [1001];
    if (issue === 'unrelated lesson') batch.category_ids.push(2);
    setLearnBatches(options,[batch]);
    if (issue === 'unrelated lesson') options.plan.word_category_ids[1004] = 2;
    const requests = await mount(page,options);
    const action = issue === 'non-daily Learn' ? page.locator('[data-ll-level-card="1"] [data-ll-level-action="learn"]') : dailyTile(page,'learn');
    await action.click();
    await expect(page.getByText(labels.launchError,{exact:true})).toBeAttached();
    expect(requests.some(req => req.action === 'll_get_words_by_category')).toBe(false);
    expect(await page.evaluate(() => window.launchedQuizzes)).toEqual([]);
  });
}

test('the daily Learn goal uses one logical session across compatible batches and resumes unseen words', async ({page}) => {
  await instrumentQuiz(page);
  await page.addInitScript(() => {
    window.appendedLearningBatches = [];
    window.LLFlashcards = {Main: {async appendBoundedSelectionChunk(categoryNames) {
      if (window.failNextLearningAppend) {
        window.failNextLearningAppend = false;
        throw new Error('Simulated continuation failure');
      }
      const data = window.llToolsFlashcardsData;
      window.appendedLearningBatches.push({
        categoryNames,
        ownership: data.sessionWordIdsByCategoryId,
        logicalIds: data.logicalSessionWordIds,
        total: data.logicalSessionTotal
      });
    }}};
  });
  const pictureWords = [1001,1002,1003,1004,1005];
  const textWords = [2001,2002,2003,2004,2005,2006,2007];
  const options = {signed:true, successful:true,
    categories:categories.map(cat => cat.id === 2 ? {...cat,learning_option_type:'text_translation'} : cat),
    summary:{review:dailyReview(goal('learn',12)),levels:{}}};
  function setRemaining(pictures, text) {
    const chunks = [
      {category_ids:[1],word_ids:pictures,target_word_ids:pictures,compatibility_key:'no-image|audio->image'},
      {category_ids:[2],word_ids:text,target_word_ids:text,compatibility_key:'no-image|audio->text'}
    ].filter(chunk => chunk.word_ids.length);
    setLearnBatches(options,chunks);
  }
  setRemaining(pictureWords,textWords);
  const requests = await mount(page,options);
  const learn = dailyTile(page,'learn');
  const closeQuiz = () => page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
  const continued = () => page.evaluate(() => window.llToolsFlashcardsData.boundedSessionContinuation());
  await expectDailyCount(learn,0,12);
  await learn.click();
  async function expectLaunch(index, ownership, logicalIds) {
    await expect.poll(() => page.evaluate(() => window.launchedQuizzes.length)).toBe(index + 1);
    expect(await page.evaluate(i => window.launchedQuizzes[i],index)).toMatchObject({mode:'learning',scope:0,ownership});
    if (logicalIds) {
      expect(await page.evaluate(() => window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(logicalIds);
    }
  }
  await expectLaunch(0,{1:pictureWords},pictureWords.concat(textWords));
  expect(await page.evaluate(() => typeof window.llToolsFlashcardsData.boundedSessionContinuation)).toBe('function');
  await expect.poll(() => requests.some(req => req.action === 'll_get_words_by_category'
    && req.candidate_word_ids === textWords.join(',') && req.include_option_pool === '1')).toBe(true);

  const remainingPictures = pictureWords.slice(2);
  setRemaining(remainingPictures,textWords);
  options.summary.review = dailyReview(goal('learn',12,2));
  await closeQuiz();
  await expectDailyCount(learn,2,12);
  expect(await page.evaluate(() => typeof window.llToolsFlashcardsData.boundedSessionContinuation)).toBe('undefined');
  await learn.click();
  const remainingWords = remainingPictures.concat(textWords);
  await expectLaunch(1,{1:remainingPictures},remainingWords);

  // The Learning player calls this continuation at its ordinary round boundary.
  // A failed append leaves the current scope available while the same exact batch is retried.
  await page.evaluate(() => { window.failNextLearningAppend = true; });
  await expect(continued()).rejects.toThrow('bounded quiz continuation failed');
  expect(await page.evaluate(() => window.llToolsFlashcardsData.sessionWordIds)).toEqual(remainingPictures);
  await continued();
  expect(await page.evaluate(() => window.appendedLearningBatches)).toEqual([
    {categoryNames:['Lesson 2'],ownership:{2:textWords},logicalIds:remainingWords,total:10}
  ]);
  expect(await page.evaluate(() => window.launchedQuizzes.length)).toBe(2);
  await expect(page.locator('#ll-study-results-actions')).toBeHidden();
  expect(await page.evaluate(() => typeof window.llToolsFlashcardsData.boundedSessionContinuation)).toBe('undefined');
  await showResults(page,'learning');
  await expect(page.locator('#ll-study-results-next-chunk')).toHaveText(labels.allLevels);

  for (const [index,remaining] of [textWords,textWords.slice(-2)].entries()) {
    const done = 12 - remaining.length;
    setRemaining([],remaining);
    options.summary.review = dailyReview(goal('learn',12,done));
    await closeQuiz();
    await expectDailyCount(learn,done,12);
    await learn.click();
    await expectLaunch(index + 2,{2:remaining});
  }
  options.summary.review = dailyReview(goal('learn',12,12));
  await closeQuiz();
  await expectDailyCount(learn,12,12);
  await expect(learn).toHaveAttribute('aria-disabled','true');
  expect(requests.filter(req => req.operation === 'launch').map(req => [req.level,req.launch_mode,req.goal_reason,req.goal_day]))
    .toEqual(Array.from({length:4},() => ['0','review','learn',day]));
  expect(requests.some(req => req.action === 'll_user_study_selection_launch_plan')).toBe(false);
});

for (const signed of [true,false]) {
  test((signed?'returning learners':'guests')+' can launch all five level quizzes from the expanded menu',async({page})=>{
    await page.setViewportSize({width:signed?1140:320,height:800});
    await instrumentQuiz(page);
    const modes=Object.keys(quizModes);
    const modeLabels=signed?quizModes:{learning:'Öğren',practice:'Tekrarla',listening:'Dinle','self-check':'Kontrol',gender:'Cinsiyet'};
    const quizTitle=signed?'Quiz modes':'Quiz modları';
    const catalog=categories.map(cat=>({...cat,gender_supported:cat.id===2,listening_supported:true}));
    const secondSummaryModes=modes.filter(mode=>mode!=='gender');
    // A signed-in learner can ignore the only lesson offering Gender in an otherwise public level.
    const levelGroups=groups.map(group=>({...group,modes:group.level===1 || signed ? modes : secondSummaryModes}));
    const ids=Array.from({length:10},(_,index)=>2010-index);
    const plan={category_ids:[2],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id=>[id,2]))};
    const requests=await mount(page,{signed,successful:true,plan,categories:catalog,groups:levelGroups,secondSummaryModes,modeLabels,quizTitle});
    const card=page.locator('[data-ll-level-card="1"]');
    const quizSection=card.getByRole('region',{name:quizTitle,exact:true});
    await expect(card.getByRole('heading',{name:quizTitle})).toBeHidden();
    await card.getByLabel('Level details · Level 1',{exact:true}).click();
    await expect(quizSection.getByRole('heading',{name:quizTitle,level:3})).toBeVisible();
    const buttons=quizSection.getByRole('button');
    await expect(buttons).toHaveCount(5);
    const learnButton=quizSection.locator('[data-ll-level-quiz-mode="learning"]');
    await expect(learnButton).toHaveCSS('background-color',await paletteColor(learnButton,'--ll-wp-pill-slate'));
    const detailHeading=card.getByRole('heading',{name:labels.stats,exact:true});
    expect(await quizSection.evaluate((section,heading)=>Boolean(section.compareDocumentPosition(heading)&Node.DOCUMENT_POSITION_FOLLOWING),await detailHeading.elementHandle())).toBe(true);
    const quizBox=await quizSection.boundingBox(), headingBox=await detailHeading.boundingBox();
    expect(quizBox.y+quizBox.height).toBeLessThanOrEqual(headingBox.y+1);
    expect(await card.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
    for(const [index,mode] of modes.entries()){
      const button=quizSection.getByRole('button',{name:modeLabels[mode]+': Level 1',exact:true});
      await expect(button).toBeVisible();
      await expect(button).toBeEnabled();
      await expect(button.getByText(modeLabels[mode],{exact:true})).toBeVisible();
      const bounds=await button.boundingBox();
      expect(bounds.height).toBeGreaterThanOrEqual(44);
      expect(await button.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
      await button.click();
      await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(index+1);
      const launched = await page.evaluate(()=>window.launchedQuizzes.at(-1));
      expect(launched).toMatchObject({mode,scope:1});
      if (!signed && mode === 'listening') {
        expect(launched.categories.slice().sort()).toEqual(catalog.filter(cat=>firstLevel.includes(cat.id)).map(cat=>cat.name).sort());
      } else {
        expect(launched.ownership).toEqual({2:ids});
      }
      if(mode==='gender') expect(await page.evaluate(()=>window.llToolsFlashcardsData.genderSessionPlan)).toMatchObject({level:2,word_ids:ids});
    }
    expect(requests.filter(req=>req.operation==='quiz').map(req=>[req.level,req.launch_mode,req.token])).toEqual(
      modes.filter(mode=>signed || mode!=='listening').map(mode=>['1',mode,'scope']));
    const second=page.locator('[data-ll-level-card="2"]');
    await second.getByLabel('Level details · Level 2',{exact:true}).click();
    await expect(second.locator('[data-ll-level-quiz-mode="gender"]')).toBeDisabled();
  });
}

test('cold and warm signed-in level Listen launch before any separate candidate hydration',async({page})=>{
  await instrumentQuiz(page);
  const catalog=categories.map(cat=>({...cat,listening_supported:true}));
  const groupsWithListen=groups.map(group=>({...group,modes:['listening']}));
  for (const coldListening of [true,false]) {
    const row={id:2002,title:'Word',audio:'/sound.mp3',image:'/thumbnail.svg'};
    const plan={category_ids:[2],session_word_ids:[row.id],word_category_ids:{2002:2},starter_rows:[row]};
    const requests=await mount(page,{signed:true,successful:true,groups:groupsWithListen,categories:catalog,
      secondSummaryModes:['listening'],plan,coldListening});
    const card=page.locator('[data-ll-level-card="1"]');
    await card.getByLabel('Level details · Level 1',{exact:true}).click();
    await card.locator('[data-ll-level-quiz-mode="listening"]').click();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
    const result=await page.evaluate(()=>window.launchedQuizzes[0]);
    expect(result.categories).toEqual(coldListening?['Lesson 2','Lesson 1']:['Lesson 2']);
    expect(requests.filter(req=>req.operation==='quiz').map(req=>req.fast_start)).toEqual(['1']);
    expect(requests.filter(req=>req.action==='ll_get_words_by_category' || req.action==='ll_get_flashcard_payload_page')).toHaveLength(0);
    await page.unrouteAll({behavior:'wait'});
  }
});

test('a guest level quiz waits for its exact selection and ignores a superseded retry',async({page})=>{
  await instrumentQuiz(page);
  await page.clock.install();
  const menuGroups=groups.map(group=>({...group,modes:['practice','self-check']}));
  const options={quizWarming:true,successful:true,groups:menuGroups};
  const openMenu=async()=>{
    const card=page.locator('[data-ll-level-card="1"]');
    await card.getByLabel('Level details · Level 1',{exact:true}).click();
    return card;
  };
  let requests=await mount(page,options);
  let card=await openMenu();
  await card.locator('[data-ll-level-quiz-mode="practice"]').click();
  const attempts=()=>requests.filter(req=>req.operation==='quiz' && req.launch_mode==='practice').length;
  await expect.poll(attempts).toBe(1);
  await page.clock.runFor(1000);
  await expect.poll(attempts).toBe(2);
  expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
  await page.clock.runFor(1000);
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  expect(attempts()).toBe(3);
  await expect(page.getByText(labels.launchError)).toHaveCount(0);

  requests=await mount(page,options);
  card=await openMenu();
  await card.locator('[data-ll-level-quiz-mode="practice"]').click();
  await expect.poll(attempts).toBe(1);
  await card.locator('[data-ll-level-quiz-mode="self-check"]').click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.map(quiz=>quiz.mode))).toEqual(['self-check']);
  await page.clock.runFor(3000);
  expect(attempts()).toBe(1);
});

for (const filter of ['hard','starred']) {
  test('opening '+filter+' explains the level count before launching its exact Practice selection',async({page})=>{
    await page.setViewportSize({width:filter==='hard' ? 320 : 1140,height:800});
    await instrumentQuiz(page);
    const ids=filter==='hard' ? [1001] : [2002,2003,2004];
    const row={due:2,hard:1,starred:3,total:12,studied:6,working:2,new:6,mastered:4,days:30,practice_category_id:2};
    const owner=filter==='hard' ? 1 : 2;
    const plan={category_ids:[owner],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id=>[id,owner]))};
    const reqs=await mount(page,{signed:true,successful:true,plan,summary:{levels:{1:row,2:{...row,due:0,hard:0,starred:0,practice_category_id:15}}}});
    const card=page.locator('[data-ll-level-card="1"]');
    const header=card.locator('.ll-level-card-head');
    await expect(header.locator('[data-ll-level-filter]')).toHaveCount(3);
    await expect(page.locator('[data-ll-level-card="2"] [data-ll-level-filter]')).toHaveCount(0);
    for(const status of ['older','hard','starred']){
      await expect(page.locator('[data-ll-level-card="2"] .ll-level-detail-panel .ll-level-stat-value.ll-level-metric-'+status)).toHaveText('0');
    }
    const due=header.locator('[data-ll-level-filter="due"]');
    await due.click();
    const badge=header.locator('[data-ll-level-filter="'+filter+'"]');
    await expect(badge).toHaveAccessibleName(labels[filter]+' · '+ids.length+' · Level 1');
    await badge.focus();
    await page.keyboard.press('Enter');
    await expect(badge).toHaveAttribute('aria-expanded','true');
    await expect(due).toHaveAttribute('aria-expanded','false');
    const preview=page.locator('#'+await badge.getAttribute('aria-controls'));
    await expect(preview.getByText(labels[filter+'Help'])).toBeVisible();
    const color=filter==='hard' ? 'rgb(246, 214, 214)' : 'rgb(253, 231, 163)';
    await expect(preview).toHaveCSS('background-color',color);
    await expect(badge.locator('.ll-level-badge')).toHaveCSS('background-color',color);
    await expect(badge.locator('.ll-level-status-icon')).toBeVisible();
    expect(await card.evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);
    const launchLabel='Practice · '+labels[filter]+' · Level 1';
    const launch=preview.getByRole('button',{name:launchLabel,exact:true});
    await expect(launch).toHaveText('Practice');
    const fallbackIcon=launch.locator('.ll-level-mode-icon');
    await expect(fallbackIcon).toHaveAttribute('data-emoji','❓');
    const textInk=await launch.getByText('Practice',{exact:true}).evaluate(el=>getComputedStyle(el).color);
    expect(await fallbackIcon.evaluate(el=>{
      const glyph=getComputedStyle(el,'::before');
      return [glyph.content,glyph.color];
    })).toEqual(['"?"',textInk]);
    expect(reqs.filter(r=>r.operation==='launch')).toHaveLength(0);
    await launch.click();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
    expect(reqs.filter(r=>r.operation==='launch').map(r=>[r.level,r.launch_mode])).toEqual([['1',filter]]);
    expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(ids);
  });
}

for (const filter of ['due', 'hard', 'starred']) {
  test('Next Set continues the same level and '+filter+' filter until its unplayed targets are exhausted',async({page})=>{
    await instrumentQuiz(page);
    const first=Array.from({length:8},(_,idx)=>2001+idx);
    const second=Array.from({length:8},(_,idx)=>2010+idx);
    const buildPlan=ids=>({category_ids:[2],session_word_ids:ids,
      word_category_ids:Object.fromEntries(ids.map(id=>[id,2]))});
    let supplyNext;
    const nextPlan=new Promise(resolve=>{supplyNext=resolve;});
    const row={total:18,mastered:2,working:16,due:0,hard:0,starred:0,[filter]:16};
    const requests=await mount(page,{signed:true,successful:true,plan:buildPlan(first),
      continuationPlans:{[first.join(',')]:nextPlan},summary:{levels:{1:row}}});
    const level=page.locator('[data-ll-level-card="1"]');
    await level.locator('[data-ll-level-filter="'+filter+'"]').click();
    await level.locator('.ll-level-filter-start:visible').click();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);

    try {
      await showResults(page,'practice');
      await expect.poll(()=>requests.filter(req=>req.finished_word_ids).length).toBe(1);
      await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
    } finally {
      supplyNext(buildPlan(second));
    }
    const scope=filter==='due' ? labels.dueLabel : labels[filter];
    const next=page.getByRole('button',{name:'Next Set · '+scope+' · Level 1',exact:true});
    await expect(next).toHaveText('Next Set');
    await expect(next).toBeVisible();
    await next.click();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(2);
    expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(second);
    expect(await page.evaluate(()=>window.launchedQuizzes[1])).toMatchObject({mode:'practice',scope:1,ownership:{2:second}});
    await showResults(page,'practice');
    await expect.poll(()=>requests.filter(req=>req.operation==='launch').map(req=>
      [req.level,req.launch_mode,req.finished_word_ids || ''])).toEqual([
      ['1',filter,''],['1',filter,first.join(',')],['1',filter,first.join(',')],['1',filter,first.concat(second).join(',')]
    ]);
    await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
    await expect(page.getByRole('button',{name:'Repeat',exact:true})).toBeVisible();
  });
}

test('Next Set rechecks the filter before opening a set that may have been unstarred',async({page})=>{
  await instrumentQuiz(page);
  const finished='2001,2003';
  const first={category_ids:[2],session_word_ids:[2001,2003],word_category_ids:{2001:2,2003:2}};
  const next={category_ids:[2],session_word_ids:[2002],word_category_ids:{2002:2}};
  const continuationPlans={[finished]:next};
  const chunks=first.session_word_ids.map(id=>({word_ids:[id],category_ids:[2]}));
  const bounded={...chunks[0],mode:'practice',chunks,chunk_count:2,matched_count:2,planned_count:2,truncated:false};
  const requests=await mount(page,{signed:true,successful:true,plan:first,continuationPlans,bounded});
  const card=page.locator('[data-ll-level-card="1"]');
  await card.locator('[data-ll-level-filter="starred"]').click();
  await card.locator('.ll-level-filter-start:visible').click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  await showResults(page,'practice');
  const nextButton=page.getByRole('button',{name:'Next Set · '+labels.starred+' · Level 1',exact:true});
  await expect(nextButton).toBeVisible();
  delete continuationPlans[finished];
  await nextButton.click();
  await expect.poll(()=>requests.filter(req=>req.finished_word_ids===finished).length).toBe(2);
  await expect(nextButton).toBeHidden();
  expect(await page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  await page.getByRole('button',{name:'Repeat',exact:true}).click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(2);
  expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(first.session_word_ids);
});

async function expectDailyGoalPending(daily) {
  await expect(daily).toHaveClass(/is-pending/);
  await expect(daily).toHaveClass(/ll-level-sheen/);
  await expect(daily).toHaveAttribute('aria-busy','true');
  await expect(daily).toHaveAttribute('aria-disabled','true');
  await expect(daily).toHaveAccessibleName(labels.loading);
  for (const part of await daily.locator(':scope > *').all()) {
    await expect(part).toBeHidden();
  }
}

test('leaving a daily quiz early shows a sheen until the saved answer updates the goal',async({page})=>{
  await page.clock.install();
  const summary={due:90,review:dailyReview(goal('due',2)),levels:{}};
  let releaseSummary;
  const refreshed=new Promise(resolve=>{releaseSummary=resolve;});
  await instrumentQuiz(page);
  const requests=await mount(page,{signed:true,successful:true,summary,progressMini:true,summaryResponses:[null,refreshed]});
  const daily=dailyTile(page);
  const due=page.locator('[data-ll-progress-mini-due]');
  await expect(due).toHaveText('90');
  await daily.click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  await page.addScriptTag({path:path.join(root,'js/flashcard-widget/progress-tracker.js')});
  const pending=page.waitForRequest(req=>req.postData()?.includes('ll_user_study_progress_batch'));
  let release;
  const delayed=new Promise(done=>{release=done;});
  await page.route(base+'/ajax',async route=>{
    const form=new URLSearchParams(route.request().postData());
    if(form.get('action')!=='ll_user_study_progress_batch') return route.fallback();
    await delayed;
    const outcomes=JSON.parse(form.get('events'));
    expect(outcomes.map(e=>[e.wordset_id,e.word_id,e.is_correct])).toEqual([[77,2002,true]]);
    summary.due=89;
    summary.review=dailyReview(goal('due',2,1));
    await route.fulfill({json:{success:true,data:{}}});
  });
  await page.evaluate(()=>{
    Object.assign(window.llToolsFlashcardsData,{isUserLoggedIn:true,ajaxurl:'/ajax',userStudyNonce:'test'});
    const tracker=window.LLFlashcards.ProgressTracker;
    tracker.trackWordOutcome({wordsetId:77,wordId:2002,categoryId:2,mode:'practice',isCorrect:true});
    tracker.flush();
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  try {
    await pending;
    await expectDailyGoalPending(daily);
    await expect(due).toHaveText('90');
    await daily.dispatchEvent('click');
    await page.clock.fastForward(300);
    expect(requests.filter(request=>request.operation==='summary')).toHaveLength(1);
    release();
    await expect.poll(()=>requests.filter(request=>request.operation==='summary').length).toBeGreaterThan(1);
    await expectDailyGoalPending(daily);
  } finally {
    release();
    releaseSummary();
  }
  await expectDailyCount(daily,1,2);
  await expect(daily).not.toHaveClass(/is-pending/);
  await expect(due).toHaveText('89');
  expect(requests.filter(request=>request.operation==='launch')).toHaveLength(1);
  await page.reload();
  await expectDailyCount(daily,1,2);
  await expect(due).toHaveText('89');
});

test('Learned Words waits through a retry and relaunches only after partial credit is saved',async({page})=>{
  await page.clock.install();
  await instrumentQuiz(page);
  const roster=Array.from({length:23},(_,index)=>2001+index);
  const planFor=ids=>({category_ids:[2],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id=>[id,2]))});
  const summary={review:dailyReview(goal('least_recent',100,77,'mastered')),levels:{}};
  const options={signed:true,successful:true,plan:planFor(roster),summary};
  const requests=await mount(page,options);
  const learned=dailyTile(page,'least_recent');
  await expectDailyCount(learned,77,100);
  await learned.click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);

  let attempts=0;
  await page.route(base+'/ajax',async route=>{
    const form=new URLSearchParams(route.request().postData());
    if(form.get('action')!=='ll_user_study_progress_batch') return route.fallback();
    attempts++;
    const events=JSON.parse(form.get('events'));
    expect(events.map(event=>[event.wordset_id,event.word_id,event.is_correct])).toEqual([[77,2001,true],[77,2002,true]]);
    if(attempts===1) return route.fulfill({status:503,json:{success:false,data:{code:'rate_limited',retry_after:2}}});
    summary.review=dailyReview(goal('least_recent',100,79,'mastered'));
    options.plan=planFor(roster.slice(2));
    return route.fulfill({json:{success:true,data:{}}});
  });
  await page.addScriptTag({path:path.join(root,'js/flashcard-widget/progress-tracker.js')});
  await page.evaluate(()=>{
    Object.assign(window.llToolsFlashcardsData,{isUserLoggedIn:true,ajaxurl:'/ajax',userStudyNonce:'test'});
    const tracker=window.LLFlashcards.ProgressTracker;
    for(const wordId of [2001,2002]) tracker.trackWordOutcome({wordsetId:77,wordId,categoryId:2,mode:'practice',isCorrect:true});
    tracker.flush();
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  await expect.poll(()=>page.evaluate(()=>window.LLFlashcards.ProgressTracker.getSyncState().backing_off)).toBe(true);
  await page.clock.fastForward(500);
  await expectDailyGoalPending(learned);
  await learned.dispatchEvent('click');
  expect(requests.filter(request=>request.operation==='summary')).toHaveLength(1);
  expect(requests.filter(request=>request.operation==='launch')).toHaveLength(1);
  await page.clock.fastForward(2100);
  await expectDailyCount(learned,79,100);
  expect(attempts).toBe(2);
  await learned.click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(2);
  expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(roster.slice(2));
});

test('a summary that starts before the last answer saves cannot reopen Learned Words',async({page})=>{
  await instrumentQuiz(page);
  let releaseOldSummary;
  const oldSummary=new Promise(resolve=>{releaseOldSummary=resolve;});
  let releaseSave;
  const save=new Promise(resolve=>{releaseSave=resolve;});
  const summary={review:dailyReview(goal('least_recent',100,77,'mastered')),levels:{}};
  const requests=await mount(page,{signed:true,summary,summaryResponses:[null,oldSummary]});
  const learned=dailyTile(page,'least_recent');
  await expectDailyCount(learned,77,100);
  await page.addScriptTag({path:path.join(root,'js/flashcard-widget/progress-tracker.js')});
  const saveRequest=page.waitForRequest(req=>req.postData()?.includes('ll_user_study_progress_batch'));
  await page.route(base+'/ajax',async route=>{
    const form=new URLSearchParams(route.request().postData());
    if(form.get('action')!=='ll_user_study_progress_batch') return route.fallback();
    await save;
    summary.review=dailyReview(goal('least_recent',100,100,'mastered'));
    return route.fulfill({json:{success:true,data:{}}});
  });
  await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
  await expect.poll(()=>requests.filter(req=>req.operation==='summary').length).toBe(2);
  await page.evaluate(()=>{
    Object.assign(window.llToolsFlashcardsData,{isUserLoggedIn:true,ajaxurl:'/ajax',userStudyNonce:'test'});
    const tracker=window.LLFlashcards.ProgressTracker;
    tracker.trackWordOutcome({wordsetId:77,wordId:2002,categoryId:2,mode:'practice',isCorrect:true});
    tracker.flush();
  });
  try {
    await saveRequest;
    const staleResponse=page.waitForResponse(res=>res.request().postData()?.includes('operation=summary'));
    releaseOldSummary({json:{success:true,data:summary}});
    await staleResponse;
    await expectDailyGoalPending(learned);
    expect(requests.filter(req=>req.operation==='summary')).toHaveLength(2);
    await learned.dispatchEvent('click');
    expect(requests.filter(req=>req.operation==='launch')).toHaveLength(0);
  } finally {
    releaseOldSummary();
    releaseSave();
  }
  await expectDailyCount(learned,100,100);
});

test('a reload with unsaved answers shows saved level progress before fetching daily goals', async ({page}) => {
  await page.addInitScript(() => {
    window.pendingAnswers = true;
    window.LLFlashcards = {ProgressTracker:{
      hasPendingWordsetSync:()=>window.pendingAnswers,
      getSyncState:()=>({can_sync:true,backing_off:true})
    }};
  });
  const saved = {total:20,mastered:15,working:5,new:0,hard:2,starred:1,due:1,
    practice_category_id:1,days:30};
  const summary = {levels:{1:{...saved,mastered:16,working:4,hard:1}},
    review:dailyReview(goal('due',5,1)),due:4};
  const requests = await mount(page,{signed:true,summary,savedLevelPreview:{levels:{1:saved}}});
  const card = page.locator('[data-ll-level-card="1"]');
  await expect(card.locator('[data-ll-level-filter="hard"]')).toHaveText('2');
  await expect(dailyBoard(page)).toHaveAttribute('aria-busy', 'true');
  await expect(dailyTile(page)).toHaveCount(0);
  expect(requests.filter(req => req.operation === 'summary').map(req => req.levels_only)).toEqual(['1']);

  await page.evaluate(() => {
    window.pendingAnswers = false;
    window.jQuery(document).trigger('lltools:offline-sync-state-changed');
  });
  await expectDailyCount(dailyTile(page),1,5);
  await expect(card.locator('[data-ll-level-filter="hard"]')).toHaveText('1');
  expect(requests.filter(req => req.operation === 'summary').map(req => req.levels_only)).toEqual(['1',undefined]);
});

test('a persistently unsaved Learned Words answer can be retried without starting a stale quiz',async({page})=>{
  await page.clock.install();
  await instrumentQuiz(page);
  const summary={review:dailyReview(goal('least_recent',100,99,'mastered')),levels:{}};
  const requests=await mount(page,{signed:true,summary});
  const learned=dailyTile(page,'least_recent');
  await expectDailyCount(learned,99,100);
  await page.addScriptTag({path:path.join(root,'js/flashcard-widget/progress-tracker.js')});
  let attempts=0;
  let allowSave=false;
  await page.route(base+'/ajax',async route=>{
    const form=new URLSearchParams(route.request().postData());
    if(form.get('action')!=='ll_user_study_progress_batch') return route.fallback();
    attempts++;
    if(!allowSave) return route.fulfill({status:500,json:{success:false,data:{code:'request_failed'}}});
    summary.review=dailyReview(goal('least_recent',100,100,'mastered'));
    return route.fulfill({json:{success:true,data:{}}});
  });
  await page.evaluate(()=>{
    Object.assign(window.llToolsFlashcardsData,{isUserLoggedIn:true,ajaxurl:'/ajax',userStudyNonce:'test'});
    const tracker=window.LLFlashcards.ProgressTracker;
    tracker.trackWordOutcome({wordsetId:77,wordId:2002,categoryId:2,mode:'practice',isCorrect:true});
    tracker.flush();
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  await page.clock.fastForward(500);
  await expect.poll(()=>attempts).toBe(2);
  await expectDailyGoalPending(learned);
  await page.clock.fastForward(21000);
  const retry=page.getByRole('button',{name:labels.retry,exact:true});
  await expect(retry).toBeVisible();
  await expectDailyCount(learned,99,100);
  await expect(learned.locator('[data-ll-daily-count]')).toBeVisible();
  await expect(learned).toHaveAttribute('aria-disabled','true');
  await expect(learned).not.toHaveClass(/is-pending|ll-level-sheen/);
  await learned.dispatchEvent('click');
  expect(attempts).toBe(2);
  expect(requests.filter(req=>req.operation==='launch')).toHaveLength(0);
  allowSave=true;
  await retry.click();
  await expectDailyCount(learned,100,100);
  expect(attempts).toBe(3);
});

test('closing an ordinary Learn quiz refreshes the daily goal after the introduction saves', async ({page}) => {
  const summary = {review:dailyReview(goal('learn',12,10)),levels:{
    1:{total:10,mastered:0,working:0,new:10,next_category_id:1,modes:['learning']}
  }};
  await instrumentQuiz(page);
  const requests = await mount(page,{signed:true,successful:true,exactLearn:true,summary,plan:{
    category_ids:[1],session_word_ids:[1002,1003],word_category_ids:{1002:1,1003:1}
  }});
  const daily = dailyTile(page,'learn');
  await expectDailyCount(daily,10,12);
  await page.locator('[data-ll-level-card="1"] [data-ll-level-action="learn"]').click();
  await expect.poll(() => page.evaluate(() => window.launchedQuizzes.length)).toBe(1);
  expect(await page.evaluate(() => window.llToolsFlashcardsData.lastLaunchPlan.details.daily_goal_reason)).toBeUndefined();

  await page.addScriptTag({path:path.join(root,'js/flashcard-widget/progress-tracker.js')});
  let saveIntroduction;
  const saved = new Promise(resolve => { saveIntroduction = resolve; });
  await page.route(base+'/ajax',async route => {
    const data = new URLSearchParams(route.request().postData());
    if (data.get('action') !== 'll_user_study_progress_batch') return route.fallback();
    const [event] = JSON.parse(data.get('events'));
    expect(event).toMatchObject({event_type:'category_study',mode:'learning',word_id:1002,wordset_id:77,payload:{units:1}});
    await saved;
    summary.review = dailyReview(goal('learn',12,11));
    await route.fulfill({json:{success:true,data:{}}});
  });
  await page.evaluate(() => {
    Object.assign(window.llToolsFlashcardsData,{isUserLoggedIn:true,ajaxurl:'/ajax',userStudyNonce:'test'});
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.trackCategoryStudy({wordsetId:77,wordId:1002,categoryName:'Lesson 1',mode:'learning',units:1});
    tracker.flush();
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  try {
    await expectDailyGoalPending(daily);
  } finally {
    saveIntroduction();
  }
  await expectDailyCount(daily,11,12);
  expect(requests.filter(request => request.operation === 'launch').map(request => request.goal_reason || '')).toEqual(['']);
});

async function mountLessonQuizButtons(page) {
  await instrumentQuiz(page);
  const groups = Array.from({length:6},(_,index) => {
    const nextId = index * 2 + 1;
    return {level:index + 1,categoryIds:[nextId,nextId + 1],contentIds:[],nextId,practiceId:nextId + 1,modes:['learning','practice']};
  });
  const levels = Object.fromEntries(groups.map(({level,nextId,practiceId}) => [level,{
    total:20,mastered:4,working:3,new:13,studied:7,next_category_id:nextId,practice_category_id:practiceId,
    practice_activity:{category_ids:[practiceId],word_count:3,focus:'working'}
  }]));
  const requests=await mount(page,{signed:true,successful:true,groups,summary:{levels,review:{reason:'due',count:3}}});
  const first = page.locator('[data-ll-level-card="1"]');
  const actions = [
    [first.locator('[data-ll-level-action="practice"]'),'--ll-wp-pill-blue'],
    [first.locator('[data-ll-level-action="learn"]'),'--ll-wp-pill-slate'],
    [page.locator('.ll-level-review-all:not([data-ll-daily-goal])'),'--ll-wp-pill-purple']
  ];
  await first.locator('.ll-level-details-toggle').click();
  actions.push([first.locator('[data-ll-level-quiz-mode="learning"]'),'--ll-wp-pill-slate']);
  return {actions,requests};
}

async function swipeFromButton(page,button,deltaX,deltaY) {
  await button.scrollIntoViewIfNeeded();
  const box=await button.boundingBox();
  const x=box.x+box.width/2,y=box.y+box.height/2;
  const touch=await page.context().newCDPSession(page);
  try {
    await touch.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});
    // Deliver a paced drag and stop before lifting, so a later tap does not just cancel a fling.
    for(const fraction of [.12,.35,.66,1,1]){
      await touch.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:x+deltaX*fraction,y:y+deltaY*fraction}]});
      await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    }
    await touch.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
  } finally { await touch.detach(); }
}

test.describe('lesson quiz buttons with a mouse',()=>{
  test.use({hasTouch:false,isMobile:false,viewport:{width:1200,height:900}});
  test('colored lesson quiz buttons keep the mouse rollover and show keyboard focus on the activity color',async({page})=>{
    const {actions} = await mountLessonQuizButtons(page);
    for (const [button,token] of actions) {
      await button.hover();
      const hoverTint = token === '--ll-wp-pill-slate' ? token : '--ll-wp-card';
      await expect(button).toHaveCSS('background-color',await paletteColor(button,hoverTint));
      await page.mouse.move(0,0);
      await button.focus();
      await page.keyboard.press('Tab');
      await page.keyboard.press('Shift+Tab');
      await expect(button).toBeFocused();
      await expect(button).toHaveCSS('outline-style','solid');
      await expect(button).toHaveCSS('background-color',await paletteColor(button,token));
    }
  });
});

test.describe('touch lesson and daily goals',()=>{
  test.use({hasTouch:true,isMobile:true,viewport:{width:390,height:844}});
  test('swiping over a lesson quiz button keeps its activity color and a later tap still launches it',async({page,browserName})=>{
    const {actions,requests} = await mountLessonQuizButtons(page);
    const [practice,blue] = actions[0];
    const starts=()=>requests.filter(request=>request.operation==='launch');
    const tint=await paletteColor(practice,blue);
    if (browserName==='chromium') {
      await practice.evaluate(el=>el.scrollIntoView({block:'center'}));
      const before=await page.evaluate(()=>scrollY);
      await swipeFromButton(page,practice,0,-135);
      await expect.poll(()=>page.evaluate(()=>scrollY)).toBeGreaterThan(before+35);
      await expect(practice).toHaveCSS('background-color',tint);
    }
    // Touch UAs can retain :hover after the finger lifts. Exercise that state for each style.
    for(const [button,token] of actions){
      await button.hover();
      await expect(button).toHaveCSS('background-color',await paletteColor(button,token));
    }
    expect(starts()).toHaveLength(0);
    await practice.evaluate(el=>el.scrollIntoView({block:'center'}));
    await practice.tap();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.map(quiz=>quiz.mode))).toEqual(['practice']);
    expect(starts().map(req=>[req.level,req.launch_mode])).toEqual([['1','practice']]);
    await expect(practice).toHaveCSS('background-color',tint);
  });

  test('Hard keeps its activity color when the gallery is swiped, hovered or keyboard focused',async({page,browserName})=>{
    const summary={review:dailyReview(goal('working',10),goal('hard',12,1),goal('starred',8),goal('gender',5)),levels:{}};
    const requests=await mount(page,{signed:true,summary});
    const hard=dailyTile(page,'hard');
    const track=dailyBoard(page).locator('[data-ll-daily-track]');
    const red=await paletteColor(hard,'--ll-wp-pill-red');
    await expect(hard).toHaveCSS('background-color',red);
    await hard.hover();
    await expect(hard).toHaveCSS('background-color',red);

    if (browserName==='chromium') {
      const start=await track.evaluate(el=>el.scrollLeft);
      await swipeFromButton(page,hard,-150,0);
      await expect.poll(()=>track.evaluate(el=>el.scrollLeft)).toBeGreaterThan(start+30);
      await expect(hard).toHaveCSS('background-color',red);
    }
    const working=dailyTile(page,'working');
    await working.focus();
    await working.press('ArrowRight');
    await expect(hard).toBeFocused();
    await expect(hard).toHaveCSS('outline-style','solid');
    await expect(hard).toHaveCSS('outline-color',await paletteColor(hard,'--ll-wp-pill-red-text'));
    await expect(hard).toHaveCSS('border-top-color',await paletteColor(hard,'--ll-wp-pill-red-border'));
    await expect(hard).toHaveCSS('background-color',red);
    expect(requests.filter(request=>request.operation==='launch')).toHaveLength(0);
  });
});

test("Today's goals permits out-of-order practice and retains a completed tile without repeating or replacing it",async({page})=>{
  await page.setViewportSize({width:390,height:820});
  await instrumentQuiz(page);
  const levels={1:{total:14,mastered:14,studied:14,working:0,new:0,due:0,next_category_id:0,practice_category_id:0}};
  const review=(due,working,hard,starred)=>dailyReview(goal('due',94,due),goal('working',78,working),
    goal('hard',3,hard),goal('starred',4,starred),goal('least_recent',6,6,'mastered'));
  const summary={due:223,review:review(0,0,0,0),levels};
  const requests=await mount(page,{signed:true,successful:true,summary});
  const board=dailyBoard(page);
  const due=dailyTile(page);
  const working=dailyTile(page,'working');
  const hard=dailyTile(page,'hard');
  const tiles=board.locator('[data-ll-daily-goal]');
  const levelCheck=page.locator('[data-ll-level-card="1"] .ll-level-complete');
  const launched=()=>requests.filter(r=>r.operation==='launch').map(r=>[r.level,r.launch_mode,r.goal_reason,r.goal_day]);
  const order=()=>tiles.evaluateAll(buttons=>buttons.map(button=>button.dataset.llDailyGoal));
  await expect(tiles).toHaveCount(5);
  expect(await order()).toEqual(['due','working','hard','starred','least_recent']);

  await hard.focus();
  await hard.scrollIntoViewIfNeeded();
  await hard.press('Enter');
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  expect(launched()).toEqual([['0','review','hard',day]]);
  summary.review=review(0,0,5,0);
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:flashcard-closed'));
  await expectDailyCount(hard,5,3);
  await expect(due).toBeFocused();
  await expect.poll(()=>due.evaluate(button=>Math.abs(button.getBoundingClientRect().left
    -button.parentElement.getBoundingClientRect().left))).toBeLessThan(8);
  await expect(hard).toHaveClass(/is-complete/);
  await expect(hard).toHaveAttribute('aria-disabled','true');
  await expect(hard.locator('.ll-level-daily-icon')).toBeVisible();
  const hit=hard.locator('[data-ll-goal-hit]');
  await expect(hit).toBeVisible();
  await expect(hard).toHaveCSS('background-color',await paletteColor(hard,'--ll-wp-pill-red'));
  await expect(hard).toHaveCSS('border-top-color',await paletteColor(hard,'--ll-wp-pill-red-border'));
  await expect(hard.locator('[data-ll-goal-check],.ll-level-glyph--forward')).toHaveCount(0);
  await expect(hard).not.toHaveText(/\d/,{useInnerText:true});
  await expect(hard).toHaveAccessibleName([labels.hard,'5 of 3',labels.goalComplete].join(' · '));
  const [activityBox,hitBox]=await Promise.all([hard.locator('.ll-level-daily-icon').boundingBox(),hit.boundingBox()]);
  expect(activityBox.y).toBeGreaterThanOrEqual(Math.floor(hitBox.y+hitBox.height));
  expect(Math.abs((hitBox.x+hitBox.width/2)-(activityBox.x+activityBox.width/2))).toBeLessThan(2);
  expect((await hard.boundingBox()).width).toBeLessThan((await working.boundingBox()).width*.8);
  await page.setViewportSize({width:1000,height:820});
  expect((await hard.boundingBox()).width).toBeLessThan((await working.boundingBox()).width*.8);
  await page.setViewportSize({width:390,height:820});
  await expectDailyCount(due,0,94);
  await expectDailyCount(working,0,78);
  expect(await order()).toEqual(['due','working','starred','hard','least_recent']);
  await expect(levelCheck).toBeVisible();

  await hard.press('Enter');
  expect(launched()).toEqual([['0','review','hard',day]]);
  const reads=requests.filter(request=>request.operation==='summary').length;
  await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
  await expect.poll(()=>requests.filter(request=>request.operation==='summary').length).toBeGreaterThan(reads);
  await page.waitForFunction(()=>window.jQuery.active===0);
  await expect(hard).toBeFocused();
  await working.focus();
  await working.press('Enter');
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(2);
  expect(launched()).toEqual([['0','review','hard',day],['0','review','working',day]]);

  summary.due=129;
  summary.review=review(94,78,5,4);
  await page.evaluate(()=>window.jQuery(document).trigger('lltools:flashcard-closed'));
  await expect(board.locator('[data-ll-daily-goal].is-complete')).toHaveCount(5);
  await expect(working).toBeFocused();
  expect(await order()).toEqual(['due','working','hard','starred','least_recent']);
  await expectDailyCount(due,94,94);
  await expectDailyCount(working,78,78);
  await page.reload();
  await expect(board.locator('[data-ll-daily-goal].is-complete')).toHaveCount(5);
  await expectDailyCount(hard,5,3);
  expect(launched()).toHaveLength(2);
});

test('flat wordsets offer staff transcription review without levels or learner progress', async ({page}) => {
  let done = 0;
  const requests = await mount(page, {signed:true, flat:true, transcriptionReview(data) {
    if (data.operation === 'summary') return {review:dailyReview(goal('orthography', 50, done)), next_reset_in:800};
    if (data.operation === 'approve') done++;
    return {day, done, target:50, item:{id:41 + done, audio_url:'/orthography-first.mp3', text:'Draft ' + done, revision:'revision-' + done}};
  }});
  const tile = dailyTile(page,'orthography');
  await expectDailyCount(tile,0,50);
  await expect(page.locator('[data-ll-level-view], .ll-level-grid, .ll-level-more')).toHaveCount(0);
  await expect(page.locator('.ll-wordset-card').first()).toBeVisible();
  await tile.click();
  const dialog = page.getByRole('dialog', {name:'Review transcriptions'});
  await expect(dialog.getByRole('textbox')).toHaveValue('Draft 0');
  await dialog.getByRole('button', {name:'Approve'}).click();
  await expect(dialog.getByRole('textbox')).toHaveValue('Draft 1');
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expectDailyCount(tile,1,50);
  await expect(page.locator('.ll-wordset-card').first()).toBeVisible();
  expect(requests.some(data => data.action === 'll_tools_wordset_levels')).toBe(false);
  expect(requests.filter(data => data.operation === 'summary')[0]).toMatchObject({
    action:'ll_tools_daily_transcription_review',nonce:'transcript-editor',wordset_id:'77'
  });
});

test('flat transcription review hides an empty goal without hiding the lessons', async ({page}) => {
  const requests = await mount(page, {signed:true, flat:true, transcriptionReview:() => ({review:dailyReview(), next_reset_in:800})});
  await expect.poll(() => requests.some(data => data.operation === 'summary')).toBe(true);
  await expect(page.locator('[data-ll-wordset-levels]')).toBeHidden();
  await expect(page.locator('.ll-wordset-card').first()).toBeVisible();
});

test('transcription review plays each item, skips without credit, and updates the daily board after approval', async ({page, browserName}) => {
  await page.setViewportSize({width: 390, height: 760});
  await page.addInitScript(mockPlayback => {
    window.__transcriptionPlayback = [];
    const play = HTMLMediaElement.prototype.play;
    HTMLMediaElement.prototype.play = function () {
      const source = this.getAttribute('src');
      const playback = mockPlayback ? Promise.resolve() : play.call(this);
      return playback.then(() => { window.__transcriptionPlayback.push(source); });
    };
  // WebKit's native media subprocess cannot read media intercepted on this fixture's .test host.
  }, browserName === 'webkit');
  const firstRecording = '/orthography-first.mp3';
  const queue = [
    {id: 11, audio_url: firstRecording, text: 'First draft', revision: 'revision-11'},
    {id: 12, audio_url: '/orthography-second.mp3', text: ' Second draft ', revision: 'revision-12'}
  ];
  const summary = {review: dailyReview(goal('orthography', 2), goal('starred', 1)), levels: {}};
  let done = 0;
  const requests = await mount(page, {
    signed: true,
    summary,
    transcriptionReview(data) {
      if (data.operation === 'skip') queue.push(queue.shift());
      if (data.operation === 'approve') {
        queue.shift();
        done++;
        summary.review = dailyReview(goal('orthography', 2, done), goal('starred', 1, 1));
      }
      return {day, done, target: 2, item: queue[0] || null};
    }
  });
  await page.route(base + '/orthography-*.mp3', route => route.fulfill({contentType: 'audio/mpeg', path: path.join(root, 'media',
    route.request().url().endsWith('/orthography-prime.mp3') ? 'daily-transcription-audio-prime.mp3' : 'right-answer.mp3')}));
  const orthography = dailyTile(page, 'orthography');
  await expect(dailyBoard(page).locator('[data-ll-daily-goal]').first()).toHaveAttribute('data-ll-daily-goal', 'orthography');
  await expect(orthography.locator('.ll-level-glyph--edit')).toBeVisible();
  await orthography.click();

  const dialog = page.getByRole('dialog', {name: 'Review transcriptions'});
  const field = dialog.getByRole('textbox', {name: 'Transcription'});
  const approvals = () => requests.filter(request => request.operation === 'approve');
  await expect(dialog).toBeVisible();
  await expect(field).toHaveValue('First draft');
  await expect.poll(() => page.evaluate(() => window.__transcriptionPlayback)).toContain(firstRecording);
  await dialog.getByRole('button', {name: 'Replay recording'}).click();
  await expect.poll(() => page.evaluate(source => window.__transcriptionPlayback.filter(src => src === source).length, firstRecording)).toBe(2);

  await dialog.getByRole('button', {name: 'Skip'}).click();
  await expect(field).toHaveValue(' Second draft ');
  await expect(dialog.getByText('0 / 2')).toBeVisible();
  expect(requests.find(request => request.operation === 'skip')).toMatchObject({recording_id: '11', revision: 'revision-11'});
  expect(approvals()).toHaveLength(0);
  await dialog.getByRole('button', {name: 'Approve'}).click();
  await expect(field).toHaveValue('First draft');
  await expect(dialog.getByText('1 / 2')).toBeVisible();
  await field.fill('Edited spelling');
  await dialog.getByRole('button', {name: 'Approve'}).click();

  await expect(dialog).toBeHidden();
  await expectDailyCount(orthography, 2, 2);
  await expectDailyCount(dailyTile(page, 'starred'), 1, 1);
  expect(approvals()).toEqual([
    expect.objectContaining({nonce: 'transcript-editor', wordset_id: '77', day, recording_id: '12', revision: 'revision-12', text: ' Second draft '}),
    expect.objectContaining({recording_id: '11', revision: 'revision-11', text: 'Edited spelling'})
  ]);
});

test('transcription review keeps a conflicting edit until the editor requests the refreshed queue', async ({page}) => {
  await page.addInitScript(() => { HTMLMediaElement.prototype.play = () => Promise.resolve(); });
  const summary = {review: dailyReview(goal('orthography', 2)), levels: {}};
  const requests = await mount(page, {
    signed: true,
    summary,
    transcriptionReview(data) {
      if (data.operation === 'approve') return {status: 409, json: {success: false, data: {code: 'edit_conflict', message: 'The recording changed.'}}};
      const stale = !!data.day;
      return {day: stale ? day : '2026-12-01', done: 0, target: 2, item: {
        id: stale ? 11 : 12, audio_url: '/recording.wav', text: stale ? 'Original draft' : 'New queue item', revision: 'revision'
      }};
    }
  });
  await dailyTile(page, 'orthography').click();
  const dialog = page.getByRole('dialog', {name: 'Review transcriptions'});
  const field = dialog.getByRole('textbox', {name: 'Transcription'});
  const approve = dialog.getByRole('button', {name: 'Approve'});
  await expect(field).toHaveValue('Original draft');
  await field.fill('Unsaved edit');
  await approve.click();
  await expect(dialog.getByRole('status')).toHaveText('The recording changed.');
  await expect(field).toHaveValue('Unsaved edit');
  await expect(approve).toBeDisabled();
  await dialog.getByRole('button', {name: 'Retry'}).click();
  await expect(field).toHaveValue('New queue item');
  await expect(approve).toBeEnabled();
  const loadRequests = requests.filter(request => request.operation === 'load');
  expect(loadRequests).toHaveLength(2);
  expect(loadRequests[1]).not.toHaveProperty('day');
});

test('transcription review resumes with its draft and retries approval and the next recording independently', async ({page}) => {
  await page.setViewportSize({width: 390, height: 760});
  await page.addInitScript(() => { HTMLMediaElement.prototype.play = () => Promise.resolve(); });
  const summary = {review: dailyReview(goal('orthography', 2)), levels: {}};
  const first = {id: 11, audio_url: '/first.mp3', text: 'Original spelling', revision: 'first'};
  const next = {id: 12, audio_url: '/second.mp3', text: 'Next recording', revision: 'second'};
  let done = 0;
  let attempts = 0;
  const requests = await mount(page, {
    signed: true,
    summary,
    transcriptionReview(data) {
      if (data.operation === 'approve') {
        if (++attempts === 1) return {status: 503, json: {success: false, data: {
          code: 'll_level_progress_unavailable', message: 'Could not load level progress.'
        }}};
        done = 1;
        summary.review = dailyReview(goal('orthography', 2, done));
        return {day, done, target: 2, item: null, load_pending: true};
      }
      return {day, done, target: 2, item: done ? next : first};
    }
  });
  await dailyTile(page, 'orthography').click();
  const dialog = page.getByRole('dialog', {name: 'Review transcriptions'});
  const field = dialog.getByRole('textbox', {name: 'Transcription'});
  const status = dialog.getByRole('status');
  const retry = dialog.getByRole('button', {name: 'Retry'});
  await expect(field).toHaveValue(first.text);
  await field.fill('Edited spelling');
  await page.evaluate(() => {
    Object.defineProperty(document, 'hidden', {configurable: true, value: true});
    document.dispatchEvent(new Event('visibilitychange'));
    delete document.hidden;
    document.dispatchEvent(new Event('visibilitychange'));
    window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}));
  });
  await dialog.getByRole('button', {name: 'Approve'}).click();
  await expect(status).toHaveText(labels.orthographySaveError);
  await expect(field).toHaveValue('Edited spelling');
  await expect(dialog.getByText('0 / 2')).toBeVisible();
  await expect(retry).toBeVisible();
  expect(requests.filter(request => request.operation === 'summary')).toHaveLength(1);
  await dialog.getByRole('button', {name: 'Replay recording'}).click();
  await expect(status).toHaveText(labels.orthographySaveError);

  await retry.click();
  await expect(dialog.getByText('1 / 2')).toBeVisible();
  await expect(status).toHaveText(labels.orthographyLoadError);
  await expect(field).toBeHidden();
  await retry.click();
  await expect(field).toHaveValue(next.text);
  await expect(dialog.getByText('1 / 2')).toBeVisible();
  await expect(retry).toBeHidden();
  expect(requests.filter(request => request.action === 'll_tools_daily_transcription_review').map(request => request.operation))
    .toEqual(['load', 'approve', 'approve', 'load']);
  for (const approval of requests.filter(request => request.operation === 'approve')) {
    expect(approval).toMatchObject({recording_id: '11', revision: first.revision, text: 'Edited spelling'});
  }
  await dialog.getByRole('button', {name: 'Close'}).click();
  await expectDailyCount(dailyTile(page, 'orthography'), 1, 2);
  await expect.poll(() => requests.filter(request => request.operation === 'summary').length).toBe(2);
});

test('transcription review undoes the latest approval and restores a draft while moving between recordings', async ({page}) => {
  await page.setViewportSize({width: 390, height: 760});
  await page.addInitScript(() => { HTMLMediaElement.prototype.play = () => Promise.resolve(); });
  const first = {id: 11, audio_url: '/first.mp3', text: 'Original spelling', revision: 'first',
    image_url: base + '/context-first.svg', image_alt: 'Olive tree'};
  const second = {id: 12, audio_url: '/second.mp3', text: 'Second spelling', revision: 'second',
    image_url: base + '/context-second.svg'};
  const third = {id: 13, audio_url: '/third.mp3', text: 'Third spelling', revision: 'third'};
  const queue = [first, second, third];
  const approved = [];
  const summary = {review: dailyReview(goal('orthography', 2)), levels: {}};
  let undoAttempts = 0;
  const requests = await mount(page, {
    signed: true,
    summary,
    transcriptionReview(data) {
      if (data.operation === 'approve') approved.push(queue.shift());
      if (data.operation === 'skip') queue.push(queue.shift());
      if (data.operation === 'undo') {
        if (++undoAttempts === 1) return {status: 503, json: {success: false, data: {code: 'll_daily_transcription_save_failed'}}};
        queue.unshift(approved.pop());
      }
      const last = approved.at(-1);
      const undo = last ? {recording_id: last.id, revision: 'undo-' + last.revision} : null;
      summary.review = dailyReview({...goal('orthography', 2, approved.length), undo_available: !!undo});
      return {day, target: 2, done: approved.length, item: approved.length < 2 ? queue[0] : null, undo};
    }
  });
  await page.route(base + '/context-*.svg', route => route.fulfill({
    contentType: 'image/svg+xml',
    body: '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="150"><circle cx="100" cy="75" r="60"/></svg>'
  }));
  const tile = dailyTile(page, 'orthography');
  await tile.click();
  const dialog = page.getByRole('dialog', {name: 'Review transcriptions'});
  const field = dialog.getByRole('textbox', {name: 'Transcription'});
  const approve = dialog.getByRole('button', {name: 'Approve'});
  const undo = dialog.getByRole('button', {name: labels.orthographyUndo});
  const status = dialog.getByRole('status');
  const picture = dialog.locator('.ll-daily-transcription-picture');
  await expect(field).toHaveValue(first.text);
  await expect(picture).toBeVisible();
  await expect(picture).toHaveAttribute('src', first.image_url);
  await expect(picture).toHaveAccessibleName(first.image_alt);
  await expect.poll(() => picture.evaluate(image => image.complete && image.naturalWidth > 0)).toBe(true);
  await expect(undo).toBeHidden();
  await field.fill('Incorrect approval');
  await approve.click();
  await expect(field).toHaveValue(second.text);
  await expect(picture).toBeVisible();
  await expect(picture).toHaveAttribute('src', second.image_url);
  await expect(picture).toHaveAttribute('alt', '');
  await field.fill('Unsaved second draft');

  await undo.click();
  await expect(status).toHaveText(labels.orthographyUndoError);
  await expect(field).toHaveValue('Unsaved second draft');
  await expect(approve).toBeDisabled();
  await expect(dialog.getByText('1 / 2')).toBeVisible();
  await dialog.getByRole('button', {name: 'Retry'}).click();
  await expect(field).toHaveValue(first.text);
  await expect(field).toBeFocused();
  await expect(picture).toBeVisible();
  await expect(picture).toHaveAttribute('src', first.image_url);
  await expect(status).toHaveText(labels.orthographyUndone);
  await expect(dialog.getByText('0 / 2')).toBeVisible();
  await expect(undo).toBeHidden();

  await approve.click();
  await expect(field).toHaveValue('Unsaved second draft');
  await dialog.getByRole('button', {name: 'Skip'}).click();
  await expect(field).toHaveValue(third.text);
  await expect(picture).toBeHidden();
  await dialog.getByRole('button', {name: 'Skip'}).click();
  await expect(field).toHaveValue('Unsaved second draft');
  await approve.click();
  await expect(status).toHaveText(labels.goalComplete);
  await expect(dialog.getByText('2 / 2')).toBeVisible();
  await expect(field).toBeHidden();
  await expect(picture).toBeHidden();
  await expect(undo).toBeVisible();
  await dialog.getByRole('button', {name: 'Close'}).click();
  await expectDailyCount(tile, 2, 2);
  await expect(tile).toBeEnabled();

  await tile.click();
  await undo.click();
  await expect(field).toHaveValue(second.text);
  await expect(picture).toBeVisible();
  await expect(picture).toHaveAttribute('src', second.image_url);
  await expect(picture).toHaveAttribute('alt', '');
  await expect(dialog.getByText('1 / 2')).toBeVisible();
  await dialog.getByRole('button', {name: 'Close'}).click();
  await expectDailyCount(tile, 1, 2);
  expect(requests.filter(request => request.operation === 'undo')).toEqual([
    expect.objectContaining({day, nonce: 'transcript-editor', wordset_id: '77', recording_id: '11', revision: 'undo-first'}),
    expect.objectContaining({day, recording_id: '11', revision: 'undo-first'}),
    expect.objectContaining({day, recording_id: '12', revision: 'undo-second'})
  ]);
});

test('no eligible daily goals leaves the level space immediately below search',async({page})=>{
  const summary={due:0,review:dailyReview(),levels:{}};
  await mount(page,{signed:true,summary});
  await expect(page.locator('.ll-level-loading-status')).toHaveCount(0);
  await expect(dailyBoard(page)).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-levels] > .ll-level-grid:first-child')).toBeVisible();
});

async function dailyEdgeBlurs(board) {
  return board.evaluate(el => {
    return ['::before', '::after'].map(pseudo => {
      const edge = getComputedStyle(el, pseudo);
      return !['none', 'normal', ''].includes(edge.content) && edge.display !== 'none' &&
        edge.visibility === 'visible' && Number(edge.opacity) > 0.01 && parseFloat(edge.width) > 0 &&
        (edge.backdropFilter || edge.webkitBackdropFilter || '').includes('blur(') &&
        (edge.maskImage || edge.webkitMaskImage || '').includes('gradient(');
    });
  });
}

for (const dir of ['ltr', 'rtl']) {
  test(`daily goals blur each physical edge only while goals extend past it (${dir})`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 720 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    const reasons = ['due', 'working', 'hard', 'starred'];
    const summary = { review: dailyReview(...reasons.map(reason => goal(reason, 10))), levels: {} };
    const requests = await mount(page, { signed: true, summary, rtl: dir === 'rtl' });
    const board = dailyBoard(page);
    const track = board.locator('[data-ll-daily-track]');
    await expect(track.locator('[data-ll-daily-goal]')).toHaveCount(4);
    const overflow = () => track.evaluate(el => el.scrollWidth - el.clientWidth);
    const scrollTo = fraction => track.evaluate((el, n) => {
      const max = el.scrollWidth - el.clientWidth;
      el.scrollTo({ left: max * n, behavior: 'instant' });
    }, dir === 'rtl' ? -fraction : fraction);
    const edges = () => dailyEdgeBlurs(board);
    const start = dir === 'rtl' ? [true, false] : [false, true];
    const end = dir === 'rtl' ? [false, true] : [true, false];

    await expect.poll(overflow).toBeGreaterThan(100);
    await expect(track).toHaveCSS('scrollbar-width', 'none');
    await expect.poll(edges).toEqual(start);
    await scrollTo(1);
    await expect.poll(edges).toEqual(end);
    await scrollTo(0.5);
    await expect.poll(edges).toEqual([true, true]);

    for (const side of ['left', 'right']) {
      const overlay = await track.evaluate((el, side) => {
        const edge = getComputedStyle(el.parentElement, side === 'left' ? '::before' : '::after');
        const strip = el.getBoundingClientRect();
        const y = strip.top + strip.height / 2;
        // Use a pixel above a real button, even if the gap between goals falls under the fade.
        let point = null;
        for (let i = 2; i < parseFloat(edge.width); i++) {
          const x = side === 'left' ? strip.left + i : strip.right - i;
          const tile = document.elementFromPoint(x, y)?.closest('[data-ll-daily-goal]');
          if (tile && el.contains(tile)) { point = { x, y, reason: tile.dataset.llDailyGoal }; break; }
        }
        return { anchor: edge.justifySelf, row: edge.gridRowStart, trackRow: getComputedStyle(el).gridRowStart,
          pointerEvents: edge.pointerEvents, point };
      }, side);
      expect(overlay.anchor).toBe(side);
      expect(overlay.row).toBe(overlay.trackRow);
      expect(overlay.pointerEvents).toBe('none');
      expect(overlay.point).not.toBeNull();
      // Capture the native click before the quiz opens so both edges can be checked on the same board.
      await track.evaluate(el => {
        el.addEventListener('click', event => {
          el.dataset.clickedGoal = event.target.closest('[data-ll-daily-goal]')?.dataset.llDailyGoal || '';
          event.stopPropagation();
        }, {capture:true, once:true});
      });
      await page.mouse.click(overlay.point.x, overlay.point.y);
      await expect(track).toHaveAttribute('data-clicked-goal', overlay.point.reason);
    }

    const first = dailyTile(page, 'due');
    const last = dailyTile(page, 'starred');
    await first.focus();
    await first.press('End');
    await expect(last).toBeFocused();
    await expect(last).toBeInViewport({ ratio: 0.98 });
    await expect.poll(edges).toEqual(end);
    await last.press('Home');
    await expect(first).toBeFocused();
    await expect.poll(edges).toEqual(start);
    await scrollTo(0.5);

    // A wider viewport clears the blur even when the user last left the track in its middle.
    await page.setViewportSize({ width: 1100, height: 720 });
    await expect.poll(overflow).toBeLessThanOrEqual(1);
    await expect.poll(edges).toEqual([false, false]);
    await page.setViewportSize({ width: 390, height: 720 });
    await scrollTo(1);
    await expect.poll(edges).toEqual(end);

    // A summary refresh replaces the track; finishing the four goals makes their compact tiles fit.
    summary.review = dailyReview(...reasons.map(reason => goal(reason, 10, 10)));
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    await expect(track.locator('.is-complete')).toHaveCount(4);
    await expect.poll(overflow).toBeLessThanOrEqual(1);
    await expect.poll(edges).toEqual([false, false]);
    expect(requests.filter(request => request.operation === 'launch')).toHaveLength(0);
  });
}

test('the daily gallery keeps the focused activity in view when other goals move behind it',async({page})=>{
  await page.setViewportSize({width:320,height:640});
  await page.emulateMedia({reducedMotion:'reduce'});
  const roster=['due','working','hard','starred','gender','least_recent'];
  const summary={review:dailyReview(...roster.map(reason=>goal(reason,5))),levels:{}};
  await mount(page,{signed:true,summary});
  const last=dailyTile(page,'least_recent');
  const track=dailyBoard(page).locator('[data-ll-daily-track]');
  await last.focus();
  await last.scrollIntoViewIfNeeded();
  await expect.poll(()=>track.evaluate(el=>el.scrollLeft)).toBeGreaterThan(100);
  const vertical=await page.evaluate(()=>window.scrollY);
  summary.review=dailyReview(...roster.map(reason=>goal(reason,5,reason==='least_recent'?0:5)));
  await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
  await expect(track.locator('.is-complete')).toHaveCount(5);
  await expect(last).toBeFocused();
  await expect(last).toBeInViewport({ratio:.98});
  expect(await page.evaluate(()=>window.scrollY)).toBe(vertical);
});

for (const [width, reducedMotion] of [[900, 'no-preference'], [320, 'no-preference'], [900, 'reduce'], [320, 'reduce']]) {
  test(`new goal completions animate and play one sound per update at ${width}px with ${reducedMotion}`, async ({page}) => {
    await page.setViewportSize({width, height: 720});
    await page.emulateMedia({reducedMotion});
    await page.addInitScript(() => {
      const feedback = {sounds: [], sparks: 0, animations: []};
      window.dailyGoalFeedback = feedback;
      window.LLToolsDailyGoalFeedback = {play: allComplete => feedback.sounds.push(allComplete)};
      const sparkSelector = '[data-ll-daily-sparks]';
      new MutationObserver(records => {
        for (const {addedNodes} of records) {
          for (const node of addedNodes) {
            if (!(node instanceof Element)) continue;
            feedback.sparks += node.matches(sparkSelector) ? 1 : node.querySelectorAll(sparkSelector).length;
          }
        }
      }).observe(document, {childList: true, subtree: true});
      const animate = Element.prototype.animate;
      Element.prototype.animate = function (...args) {
        const animation = animate.apply(this, args);
        if (this.matches('[data-ll-daily-goal]')) {
          const frames = animation.effect.getKeyframes();
          const {duration, delay} = animation.effect.getTiming();
          feedback.animations.push({goal: this.dataset.llDailyGoal, frames, duration, delay});
        }
        return animation;
      };
    });

    const summary = {review: dailyReview(goal('due', 2, 1), goal('working', 4), goal('hard', 3, 3)),
      levels: {}, next_reset_in: 3600};
    const options = {signed: true, summary, badgeCookie: 'll-new-goal-effects', receiptDay: day};
    const requests = await mount(page, options);
    const due = dailyTile(page);
    const working = dailyTile(page, 'working');
    const track = dailyBoard(page).locator('[data-ll-daily-track]');
    const feedback = () => page.evaluate(() => window.dailyGoalFeedback);
    const update = async () => {
      const reads = requests.filter(request => request.operation === 'summary').length;
      await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
      await expect.poll(() => requests.filter(request => request.operation === 'summary').length).toBe(reads + 1);
      await page.waitForFunction(() => window.jQuery.active === 0);
    };

    await expectDailyCount(due, 1, 2);
    await expectDailyCount(dailyTile(page, 'hard'), 3, 3);
    expect(await feedback()).toEqual({sounds: [], sparks: 0, animations: []});
    const oldDue = await due.boundingBox();
    const oldWorking = await working.boundingBox();
    await due.focus();
    summary.review = dailyReview(goal('due', 2, 2), goal('working', 4), goal('hard', 3, 3));
    await update();
    await expectDailyCount(due, 2, 2);
    await expect(working).toBeFocused();
    await expect(track.locator('[data-ll-daily-goal]').first()).toHaveAttribute('data-ll-daily-goal', 'working');
    await expect.poll(async () => (await feedback()).sounds).toEqual([false]);

    if (reducedMotion === 'no-preference') {
      await expect.poll(async () => (await feedback()).sparks).toBe(1);
      const {animations} = await feedback();
      for (const reason of ['due', 'working']) expect(animations.some(item => item.goal === reason
        && item.frames.length >= 2 && item.frames[0].transform !== item.frames.at(-1).transform)).toBe(true);
      const completion = animations.find(item => item.goal === 'due');
      expect(completion.duration + completion.delay).toBeGreaterThanOrEqual(900);
    } else {
      expect(await feedback()).toEqual({sounds: [false], sparks: 0, animations: []});
    }
    await expect.poll(async () => (await due.boundingBox()).width).toBeLessThan(oldDue.width * .7);
    await expect.poll(async () => (await working.boundingBox()).x).toBeLessThan(oldWorking.x);
    await update();
    expect((await feedback()).sounds).toEqual([false]);

    summary.review = dailyReview(goal('due', 2, 2), goal('working', 4, 4), goal('hard', 3, 3));
    await update();
    await expectDailyCount(working, 4, 4);
    await expect.poll(async () => (await feedback()).sounds).toEqual([false, true]);
    await update();
    expect((await feedback()).sounds).toEqual([false, true]);
    await withSlowGoalsReload(page, options, async board => {
      await expect(board.locator('.is-complete')).toHaveCount(3);
      expect(await feedback()).toEqual({sounds: [], sparks: 0, animations: []});
    });
    await expectDailyCount(working, 4, 4);
    expect(await feedback()).toEqual({sounds: [], sparks: 0, animations: []});
  });
}

test('a finished goal shrinks, emits its spark, and then moves to the end of the mobile gallery', async ({page}) => {
  await page.setViewportSize({width: 320, height: 680});
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await instrumentQuiz(page);
  const active = ['working', 'hard', 'starred', 'gender'];
  const review = done => dailyReview(goal('due', 2, done), ...active.map(reason => goal(reason, 5)), goal('least_recent', 2, 2));
  const summary = {review: review(1), levels: {}};
  await mount(page, {signed: true, successful: true, summary});
  const due = dailyTile(page);
  const track = dailyBoard(page).locator('[data-ll-daily-track]');
  await expectDailyCount(due, 1, 2);
  await expect(due).toBeInViewport({ratio: .95});
  await page.addStyleTag({content: 'body { min-height: 1200px; }'});
  await expect.poll(() => track.evaluate(el => el.scrollWidth - el.clientWidth)).toBeGreaterThan(200);
  await due.click();
  await expect.poll(() => page.evaluate(() => window.launchedQuizzes.length)).toBe(1);
  // Match a touch return from a quiz, where the opener may no longer have keyboard focus.
  const before = await due.evaluate(card => {
    card.blur();
    const box = card.getBoundingClientRect();
    const neighbor = card.nextElementSibling.getBoundingClientRect();
    return {width: box.width, center: box.x + box.width / 2, centerY: box.y + box.height / 2,
      neighborX: neighbor.x, neighborWidth: neighbor.width, scroll: card.parentElement.scrollLeft, pageScroll: window.scrollY};
  });
  expect(await page.evaluate(() => document.activeElement === document.body)).toBe(true);

  summary.review = review(2);
  await page.evaluate(initialWidth => {
    const frames = [];
    window.dailyGoalMotionFrames = frames;
    const completedGoal = '[data-ll-daily-goal="due"].is-complete';
    const sparkObserver = new MutationObserver(() => {
      const piece = document.querySelector('[data-ll-daily-sparks] > i');
      const tile = document.querySelector(completedGoal);
      if (!piece || !tile) return;
      const box = tile.getBoundingClientRect();
      window.dailyGoalSpark = {
        origin: {x: parseFloat(piece.style.left), y: parseFloat(piece.style.top)},
        center: {x: box.x + box.width / 2, y: box.y + box.height / 2},
        width: box.width,
        scroll: tile.parentElement.scrollLeft,
        pageScroll: window.scrollY
      };
      sparkObserver.disconnect();
    });
    sparkObserver.observe(document.body, {childList: true, subtree: true});

    let start = null;
    let scrolled = false;
    function sample(now) {
      const current = document.querySelector(completedGoal);
      if (current) {
        start ??= now;
        const strip = current.parentElement.getBoundingClientRect();
        const box = current.getBoundingClientRect();
        const neighbor = current.parentElement.querySelector('[data-ll-daily-goal="working"]').getBoundingClientRect();
        const overlap = Math.max(0, Math.min(strip.right, box.right) - Math.max(strip.left, box.left));
        frames.push({
          elapsed: now - start,
          width: box.width,
          center: box.x + box.width / 2,
          neighborX: neighbor.x,
          neighborWidth: neighbor.width,
          beforeSpark: !window.dailyGoalSpark,
          visible: box.width ? Number(getComputedStyle(current).opacity) * overlap / box.width : 0,
          scroll: current.parentElement.scrollLeft
        });
        if (!scrolled && box.width < initialWidth * .8 && box.width > initialWidth * .5) {
          window.scrollBy({top: 24, behavior: 'instant'});
          scrolled = true;
        }
      }
      if (start === null || now - start < 1900) requestAnimationFrame(sample);
    }
    // Sample after the gallery's own frame callback has positioned the visible strip.
    const observer = new MutationObserver(() => {
      if (!document.querySelector(completedGoal)) return;
      observer.disconnect();
      requestAnimationFrame(sample);
    });
    observer.observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
    document.body.classList.remove('ll-tools-flashcard-open');
    window.jQuery(document).trigger('lltools:flashcard-closed');
  }, before.width);
  await expectDailyCount(due, 2, 2);
  await page.waitForFunction(() => window.dailyGoalSpark);
  const spark = await page.evaluate(() => window.dailyGoalSpark);
  expect(spark.width, 'the completed card has already shrunk when the spark appears').toBeLessThan(before.width * .4);
  expect(Math.abs(spark.origin.x - spark.center.x), 'the spark comes from the completed card horizontally').toBeLessThan(4);
  expect(Math.abs(spark.origin.y - spark.center.y), 'the spark comes from the completed card vertically').toBeLessThan(4);
  expect(spark.pageScroll - before.pageScroll, 'the page scrolled during the collapse').toBeGreaterThanOrEqual(20);
  expect(Math.abs(spark.origin.y - before.centerY), 'the spark uses the position after scrolling').toBeGreaterThan(18);
  expect(Math.abs(spark.center.x - before.center), 'the completed card is still in its original slot').toBeLessThan(14);
  expect(Math.abs(spark.scroll - before.scroll), 'the gallery moves after the spark').toBeLessThan(2);
  await expect.poll(() => page.evaluate(() => window.dailyGoalMotionFrames.at(-1)?.elapsed ?? 0)).toBeGreaterThan(1790);

  const frames = await page.evaluate(() => window.dailyGoalMotionFrames);
  const nearOriginalCenter = frame => Math.abs(frame.center - before.center) < 14;
  expect(frames.some(frame => frame.elapsed >= 90 && frame.elapsed <= 330
    && frame.width >= before.width * .9 && nearOriginalCenter(frame) && frame.visible > .9),
  'the full-size card pauses in its original slot').toBe(true);
  expect(frames.some(frame => frame.width >= before.width * .45 && frame.width <= before.width * .85
    && nearOriginalCenter(frame) && frame.visible > .9), 'the card shrinks in place').toBe(true);
  const heldFrames = frames.filter(frame => frame.beforeSpark);
  expect(heldFrames.length).toBeGreaterThan(0);
  expect(Math.max(...heldFrames.map(frame => Math.abs(frame.neighborX - before.neighborX)))).toBeLessThan(2);
  expect(Math.max(...heldFrames.map(frame => Math.abs(frame.neighborWidth - before.neighborWidth)))).toBeLessThan(2);
  expect(Math.min(...frames.map(frame => frame.visible)), 'the card stays visible during the move').toBeGreaterThan(.65);
  expect(frames.some(frame => frame.elapsed > 900 && frame.width < before.width * .4
    && frame.scroll > before.scroll + 150 && frame.visible > .9), 'the mobile gallery follows the compact card').toBe(true);
  expect(await track.locator('[data-ll-daily-goal]').evaluateAll(cards => cards.map(card => card.dataset.llDailyGoal)))
    .toEqual([...active, 'due', 'least_recent']);
});

test('neighboring goals keep their full slots while two completed goals shrink and spark', async ({page}) => {
  await page.setViewportSize({width: 900, height: 720});
  await page.emulateMedia({reducedMotion: 'no-preference'});
  const reasons = ['due', 'working', 'hard', 'starred', 'gender', 'least_recent'];
  const summary = {review: dailyReview(...reasons.map(reason => goal(reason, 5))), levels: {}};
  await mount(page, {signed: true, summary});
  await expectDailyCount(dailyTile(page), 0, 5);

  const before = await page.evaluate(() => {
    const tile = reason => document.querySelector('[data-ll-daily-goal="' + reason + '"]');
    const box = reason => {
      const {left, right, width} = tile(reason).getBoundingClientRect();
      return {left, right, width};
    };
    const initial = {due: box('due'), hard: box('hard')};
    window.dailyGoalReflow = {shrinking: []};
    function sample() {
      const positions = window.dailyGoalReflow;
      if (tile('due').classList.contains('is-complete')) {
        const due = box('due');
        const frame = {hard: box('hard'), working: box('working')};
        if (due.width < initial.due.width * .85 && due.width > initial.due.width * .45) {
          positions.shrinking.push(frame);
        }
        if (document.querySelector('[data-ll-daily-sparks]')) {
          positions.spark = frame;
          return;
        }
      }
      requestAnimationFrame(sample);
    }
    requestAnimationFrame(sample);
    return initial;
  });

  summary.review = dailyReview(...reasons.map((reason, index) => goal(reason, 5, index < 2 ? 5 : 0)));
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
  await page.waitForFunction(() => window.dailyGoalReflow.spark);
  const {shrinking, spark} = await page.evaluate(() => window.dailyGoalReflow);
  expect(shrinking.length, 'a frame was sampled in the middle of the collapse').toBeGreaterThan(0);
  for (const frame of [...shrinking, spark]) {
    expect(frame.hard.left).toBeCloseTo(before.hard.left, 0);
    expect(frame.hard.width).toBeCloseTo(before.hard.width, 0);
    expect(frame.hard.left, 'the neighbor does not move under a collapsing card').toBeGreaterThan(frame.working.right);
  }
  await expect.poll(async () => (await dailyTile(page, 'hard').boundingBox()).x).toBeLessThan(before.hard.left - 100);
  await expect.poll(async () => (await dailyTile(page, 'hard').boundingBox()).width).toBeGreaterThan(before.hard.width + 5);
});

test('completing the last wrapped goal keeps animated tiles above the level cards', async ({page}) => {
  await page.setViewportSize({width: 340, height: 700});
  await page.emulateMedia({reducedMotion: 'no-preference'});
  const review = done => dailyReview(goal('due', 3, 3), goal('working', 4, 4), goal('starred', 5, done));
  const summary = {review: review(4), levels: {}};
  await mount(page, {signed: true, summary});
  const starred = dailyTile(page, 'starred');
  const track = dailyBoard(page).locator('[data-ll-daily-track]');
  await expectDailyCount(starred, 4, 5);
  // Larger text can make a goal label wrap and stretch all of the tiles.
  await page.addStyleTag({content: '.ll-level-daily-track .ll-level-review-copy > strong { font-size: 2rem; }'});
  const previousHeight = (await track.boundingBox()).height;

  await page.evaluate(() => {
    const trace = {frames: [], done: false};
    window.dailyVerticalMotion = trace;
    function sample() {
      const starred = document.querySelector('[data-ll-daily-goal="starred"].is-complete');
      if (starred?.getAnimations().length) {
        const track = starred.parentElement;
        const tileBottom = Math.max(...[...track.children].map(tile => tile.getBoundingClientRect().bottom));
        trace.frames.push({
          clip: tileBottom - track.getBoundingClientRect().bottom,
          overlap: tileBottom - document.querySelector('[data-ll-level-card="1"]').getBoundingClientRect().top
        });
      } else if (trace.frames.length) {
        trace.done = true;
        return;
      }
      requestAnimationFrame(sample);
    }
    requestAnimationFrame(sample);
  });
  summary.review = review(5);
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
  await expectDailyCount(starred, 5, 5);
  await page.waitForFunction(() => window.dailyVerticalMotion.done);

  const frames = await page.evaluate(() => window.dailyVerticalMotion.frames);
  expect(frames.length, 'sampled the completion animation').toBeGreaterThan(1);
  expect(Math.max(...frames.map(frame => frame.clip)), 'the track contains the animated tiles').toBeLessThanOrEqual(1);
  expect(Math.max(...frames.map(frame => frame.overlap)), 'the animated tiles stay above the first level card').toBeLessThanOrEqual(1);
  await expect.poll(async () => (await track.boundingBox()).height).toBeLessThan(previousHeight - 5);
});

test('daily confetti bursts from the visible goals section without moving the page when the board refreshes', async ({ page }) => {
  await page.setViewportSize({width: 800, height: 720});
  await page.emulateMedia({reducedMotion: 'no-preference'});
  const summary = {due: 1, review: dailyReview(goal('due', 2, 1), goal('hard', 1, 1)), levels: {}};
  const requests = await mount(page, {signed: true, summary});
  const board = dailyBoard(page);
  const due = dailyTile(page);
  await expectDailyCount(due, 1, 2);
  // Mimic an embedded wordset below the site header and off the horizontal center of the viewport.
  await page.addStyleTag({content: 'body { padding: 1200px 0 950px; } .ll-wordset-page { width: 400px; margin-inline: 28px auto; }'});
  await due.evaluate(el => el.focus({preventScroll: true}));
  await page.evaluate(() => window.scrollTo(0, 0));
  expect(await board.evaluate(el => el.getBoundingClientRect().top > window.innerHeight)).toBe(true);
  summary.review = dailyReview(goal('due', 2, 2), goal('hard', 1, 1));
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
  const confetti = page.locator('[data-ll-daily-confetti]');
  await expectDailyCount(due, 2, 2);
  await expect(confetti).toHaveCount(0);
  expect(await page.evaluate(() => window.scrollY)).toBe(0);

  const before = await board.evaluate(el => {
    window.scrollTo(0, window.scrollY + el.getBoundingClientRect().top - 220);
    return {top: el.getBoundingClientRect().top, scroll: window.scrollY};
  });
  expect(before.scroll).toBeGreaterThan(200);
  expect(before.top).toBeGreaterThan(150);

  await expect(confetti).toHaveCount(1);
  const burst = await confetti.elementHandle();
  const geometry = await burst.evaluate(el => {
    const center = node => {
      const box = node.getBoundingClientRect();
      return {x: box.left + box.width / 2, y: box.top + box.height / 2};
    };
    const pieces = [...el.children];
    // Seek the real animations relative to their individual delays so CPU speed cannot affect the sample.
    const sample = fraction => {
      for (const piece of pieces) {
        const [animation] = piece.getAnimations();
        const {delay, duration} = animation.effect.getTiming();
        animation.pause();
        animation.currentTime = delay + fraction * duration;
      }
      return pieces.map(center);
    };
    const starts = sample(0);
    const flight = sample(0.25);
    const ends = sample(1);
    const origins = [...document.querySelectorAll('[data-ll-daily-goal].is-complete')].map(center);
    const near = (a, b) => Math.hypot(a.x - b.x, a.y - b.y) <= 12;
    return {
      count: starts.length,
      startsAtGoals: starts.every(start => origins.some(origin => near(start, origin))),
      celebratesEachGoal: origins.every(origin => starts.some(start => near(start, origin))),
      rise: Math.max(...starts.map((start, i) => start.y - flight[i].y)),
      fall: Math.max(...ends.map((end, i) => end.y - flight[i].y)),
      left: Math.max(...starts.map((start, i) => start.x - flight[i].x)),
      right: Math.max(...starts.map((start, i) => flight[i].x - start.x))
    };
  });
  expect(geometry.count).toBeGreaterThan(1);
  expect(geometry.startsAtGoals).toBe(true);
  expect(geometry.celebratesEachGoal).toBe(true);
  for (const travel of [geometry.rise, geometry.fall, geometry.left, geometry.right]) expect(travel).toBeGreaterThan(12);

  const previousReads = requests.filter(request => request.operation === 'summary').length;
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true})));
  await expect.poll(() => requests.filter(request => request.operation === 'summary').length).toBe(previousReads + 1);
  await page.waitForFunction(() => window.jQuery.active === 0);
  expect(await burst.evaluate(el => el.isConnected)).toBe(true);
  await expect(confetti).toHaveCount(1);
  await expect(due).toBeFocused();
  expect(await board.evaluate(el => el.getBoundingClientRect().top)).toBeCloseTo(before.top, 0);
  expect(await page.evaluate(() => window.scrollY)).toBe(before.scroll);
});

for (const reducedMotion of ['no-preference','reduce']) {
  test("an all-done board celebrates only once per site day with "+reducedMotion,async({page})=>{
    await page.emulateMedia({reducedMotion});
    await page.addInitScript(()=>{
      window.dailyCelebrations=0;
      const seen=new WeakSet();
      const confetti='[data-ll-daily-confetti]';
      new MutationObserver(records=>{
        for (const record of records) {
          for (const node of record.addedNodes) {
            if (!(node instanceof Element)) continue;
            const matches=node.matches(confetti) ? [node] : node.querySelectorAll(confetti);
            for (const celebration of matches) {
              if (seen.has(celebration)) continue;
              seen.add(celebration);
              ++window.dailyCelebrations;
            }
          }
        }
      }).observe(document,{childList:true,subtree:true});
    });
    const summary={due:2,review:dailyReview(goal('due',2,2)),levels:{}};
    const requests=await mount(page,{signed:true,summary,badgeCookie:'ll-level-test-daily-board'});
    const done=dailyTile(page).locator('[data-ll-goal-hit]');
    const seen=()=>page.evaluate(()=>window.dailyCelebrations);
    const expected=reducedMotion==='reduce' ? 0 : 1;
    const update=async()=>{
      const readCount=requests.filter(r=>r.operation==='summary').length;
      await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
      await expect.poll(()=>requests.filter(r=>r.operation==='summary').length).toBe(readCount+1);
      await page.waitForFunction(()=>window.jQuery.active===0);
    };
    await expect(done).toBeVisible();
    await expect.poll(seen).toBe(expected);
    await update();
    expect(await seen()).toBe(expected);
    await page.reload();
    await expect(done).toBeVisible();
    expect(await seen()).toBe(0);
    summary.review={day:'2026-12-01',goals:[goal('due',2,2)]};
    await update();
    await expect(done).toBeVisible();
    await expect.poll(seen).toBe(expected);
  });
}

test('guests see zero due for review without a personal progress request', async ({page}) => {
  const requests = await mount(page, {progressMini: true});
  const due = page.locator('[data-ll-progress-mini-due]');
  await expect(due).toHaveText('0');
  await expect(due.locator('..')).not.toHaveClass(/is-loading/);
  await page.getByRole('button', {name: 'Browse lessons · Level 1'}).click();
  await expect(page.locator('[data-ll-level-view="level"]')).toBeVisible();
  await expect(due).toHaveText('0');
  expect(requests.filter(request => request.operation === 'summary')).toHaveLength(0);
});

test('ready levels show exact progress before other lessons finish preparing',async({page})=>{
  await instrumentQuiz(page);
  let finish;
  const partialSummary=new Promise(resolve=>{finish=resolve;});
  const starter={id:15001,title:'Word',audio:'/sound.mp3',image:'/thumbnail.svg'};
  const reqs=await mount(page,{signed:true,partialSummary,successful:true,progressMini:true,
    groups:groups.map(group=>({...group,modes:Object.keys(quizModes)})),
    categories:categories.map(cat=>({...cat,listening_supported:true})),
    plan:{category_ids:[15],session_word_ids:[starter.id],word_category_ids:{15001:15},starter_rows:[starter]}});
  const first=page.locator('[data-ll-level-card="1"]'), second=page.locator('[data-ll-level-card="2"]');
  try {
    await expect(first.getByLabel('3 Learned, 2 In progress, 5 New',{exact:true})).toBeVisible();
    await expect(first.locator('[data-ll-level-action="practice"]')).toBeVisible();
    await expect(first.locator('.ll-level-activities .ll-level-placeholder')).toHaveCount(0);
    const actions=second.locator('.ll-level-activities');
    await expect(actions.locator('.ll-level-activity.ll-level-placeholder.ll-level-sheen')).toBeVisible();
    await expect(actions.getByRole('button')).toHaveCount(0);
    await expect(second.locator('.ll-wordset-card__progress-track.is-loading')).toBeVisible();
    await expect(dailyTile(page)).toHaveCount(0);
    await expect(page.locator('.ll-wordset-progress-pill--older')).toHaveClass(/is-loading/);
    await expect(page.locator('[data-ll-progress-mini-due]')).toBeEmpty();
    await expect.poll(()=>reqs.filter(r=>r.operation==='summary').at(-1)?.ready_levels).toBe('1');
    await second.getByLabel('Level details · Level 2',{exact:true}).click();
    await second.locator('[data-ll-level-quiz-mode="listening"]').click();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes[0]?.categories)).toEqual(['Everyday Expressions']);
    expect(reqs.find(r=>r.operation==='quiz').level).toBe('2');
  } finally { finish(); }
  await expect(dailyTile(page)).toBeVisible();
  await expect(page.locator('[data-ll-progress-mini-due]')).toHaveText('2');
  await expect(page.locator('.ll-wordset-progress-pill--older')).not.toHaveClass(/is-loading/);
  await expect(second.locator('.ll-level-activities .ll-level-placeholder')).toHaveCount(0);
  await expect(second.locator('.ll-wordset-card__progress-track.is-loading')).toHaveCount(0);
});

for(const width of [390,1140]) {
  test('each pending level shows one button-sized sheen until its actions are ready at '+width+'px',async({page})=>{
    await page.setViewportSize({width,height:850});
    let release;
    const holdSummary=new Promise(done=>{release=done;});
    await mount(page,{signed:true,holdSummary,groups:groups.map(group=>({...group,modes:Object.keys(quizModes)}))});
    const first=page.locator('[data-ll-level-card="1"]');
    const actions=first.locator('.ll-level-activities');
    const pending=actions.locator('.ll-level-activity.ll-level-sheen');
    let loadingTop, loadingButton;
    try {
      const actionRows=page.locator('[data-ll-level-card] .ll-level-activities');
      await expect(actionRows).toHaveCount(groups.length);
      for(const row of await actionRows.all()){
        const placeholder=row.locator(':scope > .ll-level-activity.ll-level-placeholder.ll-level-sheen');
        await expect(placeholder).toBeVisible();
        await expect(placeholder).toHaveAttribute('aria-hidden','true');
        await expect(row).toHaveText('');
        await expect(row.getByRole('button')).toHaveCount(0);
      }
      const board=dailyBoard(page);
      const placeholders=board.locator('.ll-level-review-placeholder.ll-level-sheen');
      await expect(board).toHaveAttribute('aria-busy','true');
      await expect(placeholders).toHaveCount(3);
      const warmSheen=/rgb\(238, 229, 215\).*rgb\(253, 249, 242\)/;
      await expect(pending).toHaveCSS('background-image',warmSheen);
      await expect(placeholders.first()).toHaveCSS('background-image',warmSheen);
      await expect(board.getByRole('button')).toHaveCount(0);
      loadingTop=await placeholders.first().boundingBox();
      loadingButton=await pending.boundingBox();
    } finally { release(); }
    const daily=dailyTile(page);
    await expect(daily).toBeVisible();
    await expect(pending).toHaveCount(0);
    const readyButton=await actions.getByRole('button').first().boundingBox();
    expect(Math.abs((await daily.boundingBox()).height-loadingTop.height)).toBeLessThanOrEqual(1);
    expect(Math.abs(readyButton.height-loadingButton.height)).toBeLessThanOrEqual(1);
    expect(Math.abs(readyButton.y-loadingButton.y)).toBeLessThanOrEqual(2);
  });
}

async function withSlowGoalsReload(page, options, checkLoading) {
  let release;
  options.holdSummary = new Promise(resolve => { release = resolve; });
  try {
    const summaryRequested = page.waitForRequest(request => {
      return new URL(request.url()).pathname === '/ajax' &&
        new URLSearchParams(request.postData() || '').get('operation') === 'summary';
    });
    await page.reload();
    await summaryRequested;
    await checkLoading(dailyBoard(page));
  } finally {
    options.holdSummary = null;
    release();
  }
}

test('all seven daily goal icons stay balanced on open tiles and cached receipts', async ({page}) => {
  const reasons = ['due','learn','working','hard','starred','gender','least_recent'];
  const summary = {levels:{},next_reset_in:3600,review:dailyReview(...reasons.map(reason => goal(reason,12)))};
  const options = {signed:true,summary,badgeCookie:'ll-daily-seven',receiptDay:day,modeUi:{
    practice:{svg:practiceIcon},learning:{svg:fs.readFileSync(path.join(root,'media/learning-symbol.svg'),'utf8')},
    gender:{svg:fs.readFileSync(path.join(root,'media/gender-symbol.svg'),'utf8')}
  }};
  await mount(page,options);
  const board = dailyBoard(page);
  const tiles = board.locator('[data-ll-daily-goal]');
  const learn = dailyTile(page,'learn');
  const gender = dailyTile(page,'gender');
  await expect(tiles).toHaveCount(7);
  expect(await tiles.evaluateAll(nodes => nodes.map(node => node.dataset.llDailyGoal))).toEqual(reasons);
  await expect(learn.getByText('Learn',{exact:true})).toBeVisible();
  async function expectModeColors() {
    await expect(learn).toHaveCSS('background-color',await paletteColor(learn,'--ll-wp-pill-slate'));
    await expect(learn).toHaveCSS('border-top-color',await paletteColor(learn,'--ll-wp-pill-slate-border'));
    await expect(gender).toHaveCSS('background-color',await paletteColor(gender,'--ll-wp-card'));
    await expect(gender).toHaveCSS('border-top-color',await paletteColor(gender,'--ll-wp-border'));
    const cap = learn.locator('.ll-level-daily-icon svg path');
    await expect(cap.first()).toHaveCSS('fill','rgb(0, 0, 0)');
    await expect(cap.last()).toHaveCSS('fill','rgb(231, 185, 82)');
    const genderCircles = gender.locator('.ll-level-daily-icon svg circle');
    await expect(genderCircles.first()).toHaveCSS('stroke','rgb(157, 23, 77)');
    await expect(genderCircles.last()).toHaveCSS('stroke','rgb(30, 64, 175)');
  }
  async function drawnHeights() {
    return tiles.evaluateAll(nodes => nodes.map(node => {
      const icon = node.querySelector('.ll-level-daily-icon');
      let svg = icon.querySelector('svg');
      let size;
      if (svg) {
        size = svg.getBoundingClientRect().height;
      } else {
        // The star is a CSS mask. Measure the artwork inside its viewBox just like the inline icons.
        const pseudo = getComputedStyle(icon,'::before');
        const mask = pseudo.maskImage || pseudo.webkitMaskImage;
        const url = mask.match(/^url\(["']?(.*?)["']?\)$/)[1];
        const xml = decodeURIComponent(url.slice(url.indexOf(',')+1));
        const star = new DOMParser().parseFromString(xml,'image/svg+xml').documentElement;
        svg = icon.appendChild(document.importNode(star,true));
        size = parseFloat(pseudo.height);
      }
      const height = svg.getBBox().height * size / svg.viewBox.baseVal.height;
      if (node.dataset.llDailyGoal === 'starred') svg.remove();
      return height;
    }));
  }
  await expectModeColors();
  const heights = await drawnHeights();
  expect(Math.min(...heights)).toBeGreaterThan(11);
  expect(Math.max(...heights) / Math.min(...heights)).toBeLessThan(1.3);

  const refresh = () => page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
  summary.review = dailyReview(...reasons.map(reason => goal(reason,12,reason === 'learn' ? 12 : 0)));
  await refresh();
  await expectDailyCount(learn,12,12);
  await withSlowGoalsReload(page,options,async board => {
    await expect(board.locator('.ll-level-review-placeholder.ll-level-sheen')).toHaveCount(6);
    await expectDailyCount(learn,12,12);
  });
  await expectDailyCount(gender,0,12);
  summary.review = dailyReview(...reasons.map(reason => goal(reason,12,12)));
  await refresh();
  await expect(board.locator('.is-complete')).toHaveCount(7);
  await withSlowGoalsReload(page,options,async board => {
    await expect(board.locator('[data-ll-goal-hit]')).toHaveCount(7);
    await expect(board.locator('.ll-level-sheen')).toHaveCount(0);
    await expectModeColors();
    expect(await drawnHeights()).toEqual(heights);
  });
});

test('completed daily goals survive a slow reload while unfinished goals wait for the server', async ({ page }) => {
  const summary = { review: dailyReview(goal('due', 10, 1), goal('hard', 3, 5), goal('starred', 8), goal('gender', 6, 6)),
    levels: {}, next_reset_in: 3600 };
  const options = { signed: true, summary, badgeCookie: 'll-cache-receipts-mixed', receiptDay: day };
  const requests = await mount(page, options);
  await expectDailyCount(dailyTile(page, 'hard'), 5, 3);
  await expectDailyCount(dailyTile(page, 'gender'), 6, 6);

  // While the request waits, another device has completed Due and the updated roster no longer has Gender.
  summary.review = dailyReview(goal('due', 10, 10), goal('hard', 3, 5), goal('starred', 8, 2));
  await withSlowGoalsReload(page, options, async board => {
    await expect(board.locator('.ll-level-review-placeholder.ll-level-sheen')).toHaveCount(2);
    await expect(board.locator('.is-complete')).toHaveCount(2);
    for (const reason of ['hard', 'gender']) {
      const tile = dailyTile(page, reason);
      await expect(tile.locator('[data-ll-goal-hit]')).toBeVisible();
      await expect(tile.locator('.ll-level-daily-icon')).toBeVisible();
      await expect(tile).not.toHaveClass(/ll-level-sheen|is-pending/);
      await expect(tile).not.toHaveText(/\d/, { useInnerText: true });
      await expect(tile).toHaveAttribute('aria-disabled', 'true');
    }
    await expect(dailyTile(page, 'due')).toHaveCount(0);
    await expect(dailyTile(page, 'starred')).toHaveCount(0);
    await dailyTile(page, 'hard').press('Enter');
    expect(requests.filter(request => request.operation === 'launch')).toHaveLength(0);
  });
  await expectDailyCount(dailyTile(page, 'starred'), 2, 8);
  await expectDailyCount(dailyTile(page, 'due'), 10, 10);
  await expect(dailyTile(page, 'gender')).toHaveCount(0);
  await withSlowGoalsReload(page, options, async board => {
    await expect(board.locator('.ll-level-review-placeholder.ll-level-sheen')).toHaveCount(1);
    await expect(dailyTile(page, 'due').locator('[data-ll-goal-hit]')).toBeVisible();
    await expect(dailyTile(page, 'gender')).toHaveCount(0);
  });
});

test('a fully completed daily board shows only receipts while a reload is pending', async ({ page }) => {
  const options = { signed: true, badgeCookie: 'll-cache-finished-board', receiptDay: day,
    summary: { review: dailyReview(goal('hard', 4, 6), goal('starred', 8, 8)), levels: {}, next_reset_in: 3600 } };
  await mount(page, options);
  await expectDailyCount(dailyTile(page, 'hard'), 6, 4);
  await withSlowGoalsReload(page, options, async board => {
    await expect(board.locator('.is-complete')).toHaveCount(2);
    await expect(board.locator('[data-ll-goal-hit]')).toHaveCount(2);
    await expect(board.locator('.ll-level-sheen,.is-pending')).toHaveCount(0);
    await expect(board).not.toHaveText(/\d/, { useInnerText: true });
    await expect(page.locator('[data-ll-daily-confetti]')).toHaveCount(0);
  });
});

test('a partial summary retains confirmed daily receipts until the full board can replace them', async ({ page }) => {
  const summary = { review: dailyReview(goal('due', 2, 2), goal('hard', 3, 1)), levels: {}, next_reset_in: 3600 };
  const options = { signed: true, badgeCookie: 'll-cache-preparing', receiptDay: day, summary };
  const requests = await mount(page, options);
  const due = dailyTile(page);
  const hard = dailyTile(page, 'hard');
  await expectDailyCount(due, 2, 2);

  let finish;
  const complete = new Promise(resolve => { finish = resolve; });
  options.summaryResponses = [null, { json: { success: true, data: {
    preparing: true, levels: {}, ready_lessons: 1, ready_levels: [], resume_after: 1
  } } }, complete];
  try {
    await page.reload();
    await expect.poll(() => requests.filter(request => request.operation === 'summary').length).toBe(3);
    await expectDailyCount(due, 2, 2);
    await expect(due).not.toHaveClass(/is-pending|ll-level-sheen/);
    await expect(dailyBoard(page).locator('.ll-level-review-placeholder.ll-level-sheen')).toHaveCount(1);
  } finally {
    finish({ json: { success: true, data: { ...summary, review: dailyReview(goal('due', 3, 2), goal('hard', 3, 3)) } } });
  }
  await expectDailyCount(due, 2, 3);
  await expectDailyCount(hard, 3, 3);

  let release;
  options.holdSummary = new Promise(resolve => { release = resolve; });
  try {
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    await expectDailyGoalPending(due);
    await expect(hard.locator('[data-ll-goal-hit]')).toBeVisible();
    await expect(hard).not.toHaveClass(/is-pending|ll-level-sheen/);
  } finally { release(); }
});

test('a cached goal disappears at site midnight while the first summary is still loading', async ({ page }) => {
  await page.clock.install();
  const options = { signed: true, badgeCookie: 'll-cache-midnight', receiptDay: day, receiptResetIn: 2,
    summary: { review: dailyReview(goal('starred', 3, 3)), levels: {}, next_reset_in: 3600 } };
  await mount(page, options);
  const starred = dailyTile(page, 'starred');
  await expectDailyCount(starred, 3, 3);
  options.summary.review = { day: '2026-12-01', goals: [goal('working', 4)] };
  await withSlowGoalsReload(page, options, async board => {
    await expectDailyCount(starred, 3, 3);
    await page.clock.fastForward(2100);
    await expect(starred).toHaveCount(0);
    await expect(board.locator('.ll-level-review-placeholder.ll-level-sheen').first()).toBeVisible();
  });
  await expectDailyCount(dailyTile(page, 'working'), 0, 4);
});

for (const scenario of ['new site day', 'different account scope', 'malformed cookie', 'blocked storage']) {
  test('daily receipts fall back to loading for ' + scenario, async ({ page }) => {
    const summary = { review: dailyReview(goal('hard', 2, 2)), levels: {}, next_reset_in: 3600 };
    const options = { signed: true, summary, badgeCookie: 'll-cache-isolation-a', receiptDay: day };
    if (scenario === 'blocked storage') {
      await page.addInitScript(() => {
        const deny = () => { throw new DOMException('Cookies disabled', 'SecurityError'); };
        Object.defineProperty(document, 'cookie', { get: deny, set: deny });
      });
    }
    await mount(page, options);
    await expectDailyCount(dailyTile(page, 'hard'), 2, 2);
    const stored = async () => (await page.context().cookies(base)).some(item => item.name === options.badgeCookie + '_daily');
    await expect.poll(stored).toBe(scenario !== 'blocked storage');
    if (scenario === 'new site day') {
      options.receiptDay = '2026-12-01';
    } else if (scenario === 'different account scope') {
      options.badgeCookie = 'll-cache-isolation-b';
    } else if (scenario === 'malformed cookie') {
      await page.context().addCookies([{ url: base, name: options.badgeCookie + '_daily', value: day + '|1|broken' }]);
    }
    summary.review = { day: options.receiptDay, goals: [goal('working', 3)] };
    await withSlowGoalsReload(page, options, async board => {
      await expect(board.locator('.ll-level-review-placeholder.ll-level-sheen').first()).toBeVisible();
      await expect(board.locator('[data-ll-goal-hit]')).toHaveCount(0);
      await expect(dailyTile(page, 'hard')).toHaveCount(0);
    });
    await expectDailyCount(dailyTile(page, 'working'), 0, 3);
    await expect(dailyTile(page, 'hard')).toHaveCount(0);
  });
}

test('an open wordset refreshes the board once at site midnight',async({page})=>{
  await page.clock.install();
  const summary={due:12,review:dailyReview(goal('hard',3,2)),levels:{},next_reset_in:45};
  let release;
  const response=new Promise(resolve=>{release=resolve;});
  const requests=await mount(page,{signed:true,summary,summaryResponses:[null,response]});
  const hard=dailyTile(page,'hard');
  await expectDailyCount(hard,2,3);
  await page.clock.fastForward(46000);
  try {
    // Unlike a same-day refresh, an expired goal is replaced by a loading slot.
    await expect(hard).toHaveCount(0);
    await expect(dailyBoard(page).locator('.ll-level-review-placeholder.ll-level-sheen').first()).toBeVisible();
    await expect.poll(()=>requests.filter(request=>request.operation==='summary').length).toBe(2);
  } finally {
    summary.review={day:'2026-12-01',goals:[goal('due',10)]};
    summary.next_reset_in=86400;
    release();
  }
  await expectDailyCount(dailyTile(page),0,10);
  await expect(hard).toHaveCount(0);
  await page.clock.fastForward(15000);
  expect(requests.filter(request=>request.operation==='summary')).toHaveLength(2);
});

test.describe('daily goals with cold lesson data',()=>{
  test.use({viewport:{width:390,height:820},hasTouch:true});
  const summary={levels:{},review:dailyReview(goal('working',50),goal('hard',50))};
  const preparing=cursor=>({status:503,json:{success:false,data:{
    code:'ll_level_progress_preparing',retry_after:2,resume_after:cursor
  }}});

  test('one tap waits for the selected goal across preparation batches',async({page})=>{
    await instrumentQuiz(page);
    const ids=Array.from({length:50},(_,i)=>2001+i);
    const plan={category_ids:[2],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id=>[id,2]))};
    const requests=await mount(page,{signed:true,successful:true,summary,plan,
      launchResponses:[preparing(5),preparing(13)]});
    await dailyTile(page,'hard').tap();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.map(quiz=>quiz.mode)),{timeout:9000}).toEqual(['practice']);
    expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(ids);
    expect(requests.filter(r=>r.operation==='launch').map(r=>[r.launch_mode,r.goal_reason,r.goal_day,r.resume_after]))
      .toEqual([['review','hard',day,undefined],['review','hard',day,'5'],['review','hard',day,'13']]);
    expect(requests.filter(r=>r.operation==='summary')).toHaveLength(1);
    await expect(page.getByText(labels.launchError)).toHaveCount(0);
  });

  test('one tap on the working goal accepts a slow loader that finishes before the resumed plan', async ({page}) => {
    await instrumentQuiz(page);
    await page.clock.install();
    let release;
    const deferredQuizLoader = new Promise(resolve => { release = resolve; });
    const requests = await mount(page, {signed: true, successful: true, summary, deferredQuizLoader,
      launchResponses: [{...preparing(13), headers: {'Retry-After': '40'}}]});
    try {
      const preparingResponse = page.waitForResponse(response => response.status() === 503);
      await dailyTile(page, 'working').tap();
      await preparingResponse;
      await page.waitForFunction(() => window.jQuery.active === 0);
      await page.clock.fastForward(35000);
      expect(await page.evaluate(() => typeof window.FlashcardLoader)).toBe('undefined');
      expect(requests.filter(r => r.operation === 'launch')).toHaveLength(1);
      await expect(page.locator('#ll-wordset-quiz-reload')).toHaveCount(0);
    } finally {
      release();
    }
    await expect(page.locator('template[data-ll-quiz-assets]')).toHaveCount(0);
    expect(await page.evaluate(() => window.launchedQuizzes)).toEqual([]);
    await page.clock.fastForward(6000);
    await expect.poll(() => page.evaluate(() => window.launchedQuizzes)).toMatchObject([{
      mode: 'practice', scope: 0, ownership: {2: [2002]}
    }]);
    expect(requests.filter(r => r.operation === 'launch').map(r => [r.launch_mode, r.goal_reason, r.goal_day, r.resume_after]))
      .toEqual([['review', 'working', day, undefined], ['review', 'working', day, '13']]);
    await expect(page.locator('#ll-wordset-quiz-reload')).toHaveCount(0);
  });

  test('a transient 502 during working goal preparation retries the same day and cursor', async ({page}) => {
    await instrumentQuiz(page);
    await page.clock.install();
    const requests = await mount(page, {signed: true, successful: true, summary,
      launchResponses: [preparing(13), {status: 502, contentType: 'text/html', body: 'Bad gateway'}]});
    const preparingResponse = page.waitForResponse(response => response.status() === 503);
    await dailyTile(page, 'working').tap();
    await preparingResponse;
    await page.waitForFunction(() => window.jQuery.active === 0);
    const gatewayError = page.waitForResponse(response => response.status() === 502);
    await page.clock.fastForward(2100);
    await gatewayError;
    await page.waitForFunction(() => window.jQuery.active === 0);
    await page.clock.fastForward(10000);
    await expect.poll(() => page.evaluate(() => window.launchedQuizzes)).toMatchObject([{
      mode: 'practice', scope: 0, ownership: {2: [2002]}
    }]);
    expect(requests.filter(r => r.operation === 'launch').map(r => [r.launch_mode, r.goal_reason, r.goal_day, r.resume_after]))
      .toEqual([['review', 'working', day, undefined], ['review', 'working', day, '13'], ['review', 'working', day, '13']]);
    await expect(page.getByText(labels.launchError)).toHaveCount(0);
  });

  test('one tap on the working goal retries a failed asset without repeating completed scripts', async ({page}) => {
    await instrumentQuiz(page);
    const requests = await mount(page, {signed: true, successful: true, summary, deferredQuizLoader: Promise.resolve()});
    await page.evaluate(() => {
      window.setupRuns = 0;
      window.failedScripts = 0;
      const setup = document.createElement('script');
      setup.textContent = 'window.setupRuns++;';
      const content = document.querySelector('template[data-ll-quiz-assets]').content;
      content.querySelector('script').setAttribute('src', '/loader.js?ver=123');
      content.prepend(setup);
      document.addEventListener('error', event => {
        if (event.target.matches?.('script[src="/loader.js?ver=123"]')) window.failedScripts++;
      }, true);
    });
    await page.route(base + '/loader.js?ver=123', route => route.abort('failed'));
    await dailyTile(page, 'working').tap();
    await expect.poll(() => page.evaluate(() => window.launchedQuizzes)).toMatchObject([{
      mode: 'practice', scope: 0, ownership: {2: [2002]}
    }]);
    expect(await page.evaluate(() => [window.failedScripts, window.setupRuns])).toEqual([1, 1]);
    await expect(page.locator('script[src*="/loader.js"]')).toHaveAttribute('src', base + '/loader.js?ver=123&ll_retry=1');
    await expect(page.locator('template[data-ll-quiz-assets]')).toHaveCount(0);
    expect(requests.filter(r => r.operation === 'launch').map(r => r.goal_reason)).toEqual(['working']);
    expect(requests.filter(r => r.action === 'll_get_words_by_category')).toHaveLength(1);
  });

  test('a preparation delay beyond the launch deadline releases the activity',async({page})=>{
    await instrumentQuiz(page);
    const requests=await mount(page,{signed:true,successful:true,summary,
      launchResponses:[{...preparing(5),headers:{'Retry-After':'181'}}]});
    await dailyTile(page,'working').tap();
    await expect(page.getByText(labels.launchError)).toBeVisible();
    await expect(page.locator('body')).not.toHaveClass(/ll-tools-flashcard-open/);
    expect(requests.filter(r=>r.operation==='launch')).toHaveLength(1);
    expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
  });

  test('closing a pending goal cancels its retry and leaves the next goal independent',async({page})=>{
    await instrumentQuiz(page);
    await page.clock.install();
    const requests=await mount(page,{signed:true,successful:true,summary,launchResponses:[preparing(5)]});
    const launches=()=>requests.filter(r=>r.operation==='launch');
    const first=page.waitForResponse(res=>res.status()===503);
    await dailyTile(page,'working').tap();
    await first;
    await page.clock.runFor(500);
    await expect(page.locator('body')).toHaveClass(/ll-tools-flashcard-open/);
    await page.evaluate(()=>window.jQuery(document).trigger('lltools:flashcard-closed'));
    await page.clock.runFor(3000);
    expect(launches()).toHaveLength(1);
    expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
    await dailyTile(page,'hard').tap();
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
    expect(launches().map(r=>[r.goal_reason,r.resume_after])).toEqual([['working',undefined],['hard',undefined]]);
  });
});

for (const scenario of ['stale day error','wrong goal success']) {
  test('a '+scenario+' refreshes the board without launching a replacement quiz',async({page})=>{
    await instrumentQuiz(page);
    const updated={json:{success:true,data:{due:2,levels:{},review:{day:'2026-12-01',goals:[goal('working',3)]}}}};
    const launch=scenario==='stale day error'
      ? {launchFailure:{status:409,json:{success:false,data:{code:'ll_level_goal_changed'}}}}
      : {plan:{reason:'working',category_ids:[2],session_word_ids:[2002],word_category_ids:{2002:2}}};
    const requests=await mount(page,{signed:true,successful:true,summaryResponses:[null,updated],...launch});
    await dailyTile(page).click();
    await expectDailyCount(dailyTile(page,'working'),0,3);
    await expect(dailyTile(page)).toHaveCount(0);
    expect(requests.filter(r=>r.operation==='launch').map(r=>[r.level,r.launch_mode,r.goal_reason,r.goal_day]))
      .toEqual([['0','review','due',day]]);
    await expect(page.getByText(labels.launchError)).toHaveCount(0);
    expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
  });
}

test('partial summaries resume after the last lesson and fluctuating readiness cannot keep a page loading forever',async({page})=>{
  const start = Date.UTC(2026,10,30,12);
  await page.clock.install({time:new Date(start)});
  const partial = (ready, cursor, levels = {}) => ({json:{success:true,data:{
    preparing:true, ready_lessons:ready, ready_levels:[1], resume_after:cursor, levels
  }}});
  let resolveSecond, resolveThird;
  const second = new Promise(resolve=>{resolveSecond=resolve;});
  const third = new Promise(resolve=>{resolveThird=resolve;});
  const row = {total:10,mastered:4,studied:6,working:2,new:4,next_category_id:1,practice_category_id:2,days:30};
  const requests = await mount(page,{signed:true,summaryResponses:[partial(8,5,{1:row}),second,third]});
  const summaries = () => requests.filter(request=>request.operation==='summary');
  const retry = page.getByRole('button',{name:labels.retry,exact:true});
  try {
    await expect.poll(()=>summaries().length).toBe(2);
    expect(summaries()[1].resume_after).toBe('5');
    await page.clock.setSystemTime(new Date(start+120000));
    resolveSecond(partial(7,9));
    await expect.poll(()=>summaries().length).toBe(3);
    expect(summaries()[2].resume_after).toBe('9');
    await page.clock.setSystemTime(new Date(start+190000));
    resolveThird(partial(8,14));
    await expect(retry).toBeVisible();
    await expect(page.locator('[data-ll-level-card="1"] .ll-level-activity')).toHaveCount(2);
    await retry.click();
    await expect(dailyTile(page)).toBeVisible();
    await expect(retry).toHaveCount(0);
  } finally {
    resolveSecond(partial(7,9));
    resolveThird(partial(8,14));
  }
});

test('a transient daily goal refresh retries automatically with the last confirmed count visible',async({page})=>{
  const summary={due:12,review:dailyReview(goal('due',6,1)),levels:{},next_reset_in:3600};
  const rateLimited={status:429,headers:{'Retry-After':'1'},
    json:{success:false,data:{code:'rate_limited'}}};
  let releaseAutomatic;
  const automatic=new Promise(resolve=>{releaseAutomatic=resolve;});
  const requests=await mount(page,{signed:true,progressMini:true,summary,summaryResponses:[null,rateLimited,automatic]});
  const reads=()=>requests.filter(request=>request.operation==='summary').length;
  const daily=dailyTile(page);
  const count=daily.locator('[data-ll-daily-count]');
  const due=page.locator('[data-ll-progress-mini-due]');
  const retry=page.getByRole('button',{name:labels.retry,exact:true});
  await expectDailyCount(daily,1,6);

  try {
    await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
    await expect.poll(reads).toBe(3);
    await expect(count).toBeVisible();
    await expectDailyCount(daily,1,6);
    await expect(daily).toHaveAttribute('aria-disabled','true');
    await expect(due).toHaveText('12');
    await expect(retry).toHaveCount(0);
    await daily.dispatchEvent('click');
    expect(requests.filter(request=>request.operation==='launch')).toHaveLength(0);
  } finally {
    summary.review=dailyReview(goal('due',6,2));
    summary.due=10;
    releaseAutomatic();
  }
  await expectDailyCount(daily,2,6);
  await expect(due).toHaveText('10');
  await expect(daily).toBeEnabled();
  await expect(retry).toHaveCount(0);
});

test('the initial progress load recovers from short maintenance and respects rate-limit backoff',async({page})=>{
  const maintenance = {
    status:503,contentType:'text/html',headers:{'Retry-After':'600'},
    body:'<!doctype html><title>Scheduled Maintenance</title><h1>The website is undergoing scheduled maintenance.</h1><footer>Powered by WP Toolkit</footer>'
  };
  const rateLimited = {status:429,headers:{'Retry-After':'4'},json:{success:false,data:{code:'rate_limited'}}};
  const gateway = {status:502,contentType:'text/html',body:'<h1>Bad Gateway</h1>'};
  const summary = {due:12,review:dailyReview(goal('due',5,1)),levels:{},next_reset_in:3600};
  const sentAt = [];
  page.on('request',request => {
    if (new URLSearchParams(request.postData() || '').get('operation') === 'summary') sentAt.push(Date.now());
  });
  await mount(page,{signed:true,progressMini:true,summary,summaryResponses:[maintenance,rateLimited,gateway]});
  const retry = page.getByRole('button',{name:labels.retry,exact:true});
  await expect(page.locator('[data-ll-daily-goals]')).toHaveAttribute('aria-busy','true');
  await expect(retry).toHaveCount(0);
  await expect(dailyTile(page).locator('[data-ll-daily-count]')).toHaveText('1 / 5',{timeout:15000});
  await expect(page.locator('[data-ll-progress-mini-due]')).toHaveText('12');
  await expect(retry).toHaveCount(0);
  expect(sentAt).toHaveLength(4);
  expect(sentAt[2] - sentAt[1]).toBeGreaterThanOrEqual(3900);
});

test('an unrelated long Retry-After does not trigger an early progress request',async({page})=>{
  await page.clock.install();
  const unavailable = {status:503,contentType:'text/html',headers:{'Retry-After':'600'},body:'<h1>Service Unavailable</h1>'};
  const requests = await mount(page,{signed:true,summaryResponses:[unavailable]});
  await expect(page.getByRole('button',{name:labels.retry,exact:true})).toBeVisible();
  await page.clock.fastForward(13000);
  expect(requests.filter(request=>request.operation==='summary')).toHaveLength(1);
});

test('a persistent daily goal refresh failure preserves progress and allows manual Retry',async({page})=>{
  const summary={due:12,review:dailyReview(goal('due',6,1)),levels:{},next_reset_in:3600};
  const unavailable={status:503,json:{success:false,data:{code:'ll_level_progress_unavailable',retry_after:1}}};
  let releaseManual;
  const manual=new Promise(resolve=>{releaseManual=resolve;});
  const requests=await mount(page,{signed:true,progressMini:true,summary,summaryResponses:[null,unavailable,unavailable,manual]});
  const reads=()=>requests.filter(request=>request.operation==='summary').length;
  const daily=dailyTile(page);
  const count=daily.locator('[data-ll-daily-count]');
  const due=page.locator('[data-ll-progress-mini-due]');
  const retry=page.getByRole('button',{name:labels.retry,exact:true});
  await expectDailyCount(daily,1,6);

  try {
    await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
    await expect(retry).toBeVisible();
    expect(reads()).toBe(3);
    await expect(count).toBeVisible();
    await expectDailyCount(daily,1,6);
    await expect(daily).toHaveAttribute('aria-disabled','true');
    await expect(daily).not.toHaveClass(/is-pending|ll-level-sheen/);
    await expect(due).toHaveText('12');
    await daily.dispatchEvent('click');
    expect(requests.filter(request=>request.operation==='launch')).toHaveLength(0);

    await retry.click();
    await expect.poll(reads).toBe(4);
    await expect(count).toBeVisible();
    await expect(daily).toHaveAttribute('aria-disabled','true');
  } finally {
    summary.review=dailyReview(goal('due',6,2));
    summary.due=10;
    releaseManual();
  }
  await expectDailyCount(daily,2,6);
  await expect(due).toHaveText('10');
  await expect(daily).toBeEnabled();
  await expect(retry).toHaveCount(0);
});

test('a retained unfinished goal disappears at site midnight before the next board responds',async({page})=>{
  await page.clock.install({time:new Date('2026-11-30T23:59:30Z')});
  const summary={due:12,review:dailyReview(goal('due',6,1)),levels:{},next_reset_in:30};
  const unavailable={status:503,json:{success:false,data:{code:'ll_level_progress_unavailable',retry_after:1}}};
  let releaseNewDay;
  const newDay=new Promise(resolve=>{releaseNewDay=resolve;});
  const requests=await mount(page,{signed:true,summary,summaryResponses:[null,unavailable,unavailable,newDay]});
  const daily=dailyTile(page);
  const retry=page.getByRole('button',{name:labels.retry,exact:true});
  await expectDailyCount(daily,1,6);

  try {
    await page.evaluate(()=>window.jQuery(document).trigger('lltools:progress-updated'));
    await expect(retry).toBeVisible();
    await expect(daily.locator('[data-ll-daily-count]')).toBeVisible();
    await expect(daily).toHaveAttribute('aria-disabled','true');

    await page.clock.fastForward(31000);
    await expect.poll(()=>requests.filter(request=>request.operation==='summary').length).toBe(4);
    await expect(daily).toHaveCount(0);
  } finally {
    summary.review={day:'2026-12-01',goals:[goal('working',4)]};
    summary.next_reset_in=3600;
    releaseNewDay();
  }
  await expectDailyCount(dailyTile(page,'working'),0,4);
  await expect(daily).toHaveCount(0);
  await expect(retry).toHaveCount(0);
});

test('daily practice prefetches one batch after launch and shares it with a waiting continuation',async({page})=>{
  const ids=Array.from({length:16},(_,i)=>2001+i);
  const plan={category_ids:[2],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id=>[id,2]))};
  await instrumentQuiz(page);
  await page.addInitScript(()=>{
    window.appendedTargets=[];
    window.LLFlashcards={Main:{appendBoundedSelectionChunk(){
      window.appendedTargets.push(window.llToolsFlashcardsData.sessionWordIds.slice());
    }}};
  });
  let release;
  const until=new Promise(resolve=>{release=resolve;});
  const reqs=await mount(page,{signed:true,successful:true,plan,holdCandidate:{id:String(ids[12]),until}});
  await dailyTile(page).click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  const hydrated=()=>reqs.filter(r=>r.action==='ll_get_words_by_category').map(r=>r.candidate_word_ids.split(',').map(Number));
  await expect.poll(hydrated).toEqual([ids.slice(0,12),ids.slice(12)]);
  expect(reqs.filter(r=>r.action==='ll_get_words_by_category').every(r=>r.include_option_pool==='1')).toBe(true);
  expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionTotal)).toBe(16);
  const continuation=page.evaluate(()=>window.llToolsFlashcardsData.boundedSessionContinuation());
  release();
  await continuation;
  expect(hydrated()).toEqual([ids.slice(0,12),ids.slice(12)]);
  expect(await page.evaluate(()=>window.appendedTargets)).toEqual([ids.slice(12)]);
  expect(await page.evaluate(()=>window.launchedQuizzes.length)).toBe(1);
  expect(await page.evaluate(()=>window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(ids);
});

test('a mismatched exact batch owner is rejected before fetching candidate words',async({page})=>{
  const plan={category_ids:[1,2],session_word_ids:[2002],word_category_ids:{2002:2}};
  const chunk={category_ids:[1],word_ids:[2002]};
  const bounded={...chunk,mode:'practice',chunks:[chunk],chunk_count:1,matched_count:1,planned_count:1,truncated:false};
  const reqs=await mount(page,{signed:true,successful:true,plan,bounded});
  await dailyTile(page).click();
  await expect(page.getByText('Could not start this activity.')).toBeVisible();
  expect(reqs.filter(r=>r.action==='ll_get_words_by_category' || r.action==='ll_get_flashcard_payload_page')).toHaveLength(0);
});

test('closing a level quiz aborts its speculative batch before another launch',async({page})=>{
  await instrumentQuiz(page);
  await page.addInitScript(()=>{
    window.canceledQuizReads=[];
    const send=XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send=function(body) {
      const ids=new URLSearchParams(String(body)).get('candidate_word_ids');
      if (ids) this.addEventListener('abort',()=>window.canceledQuizReads.push(ids));
      return send.call(this,body);
    };
  });
  const ids=Array.from({length:16},(_,i)=>2001+i);
  const plan={category_ids:[2],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id=>[id,2]))};
  let release;
  const until=new Promise(resolve=>{release=resolve;});
  const reqs=await mount(page,{signed:true,successful:true,plan,holdCandidate:{id:String(ids[12]),until}});
  try {
    await dailyTile(page).click();
    await expect.poll(()=>reqs.filter(r=>r.action==='ll_get_words_by_category').length).toBe(2);
    await page.evaluate(()=>window.jQuery(document).trigger('lltools:flashcard-closed'));
    await expect.poll(()=>page.evaluate(()=>window.canceledQuizReads)).toEqual([ids.slice(12).join(',')]);
    expect(await page.evaluate(()=>window.llToolsFlashcardsData.boundedSessionContinuation)).toBeUndefined();
  } finally {
    release();
  }
});

test('one-word review and Repeat keep the exact target, then another level starts with a fresh scope',async({page})=>{
  await instrumentQuiz(page);
  const reqs=await mount(page,{signed:true,successful:true});
  await dailyTile(page).click();
  const review={mode:'practice',categories:['Lesson 2'],scope:0,ownership:{'2':[2002]}};
  const quizzes=()=>page.evaluate(()=>window.launchedQuizzes);
  await expect.poll(quizzes).toEqual([review]);
  expect(reqs.filter(r=>r.action==='ll_get_words_by_category').map(r=>[r.candidate_word_ids,r.include_option_pool])).toEqual([['2002','1']]);
  await showResults(page,'practice');
  await expect(page.getByRole('button',{name:'Back to levels'})).toBeVisible();
  await page.getByRole('button',{name:'Repeat'}).click();
  await expect.poll(quizzes).toEqual([review,review]);
  await showResults(page,'practice');
  await page.getByRole('button',{name:'Back to levels'}).click();
  await page.locator('[data-ll-level-card="2"] [data-ll-level-action="learn"]').click();
  await expect.poll(quizzes).toEqual([review,review,{mode:'learning',categories:['Everyday Expressions'],scope:2}]);
  await showResults(page,'learning');
  await expect(page.getByRole('button',{name:'Continue Level 2'})).toBeVisible();
  await page.getByRole('button',{name:'Continue Level 2'}).click();
  await expect.poll(()=>reqs.filter(r=>r.operation==='launch').map(r=>r.level)).toEqual(['0','2','2']);
});

test('per-level review uses server-assigned category ownership for overlapping words and remains in that level',async({page})=>{
  await instrumentQuiz(page);
  await mount(page,{signed:true,successful:true,overlap:true});
  await page.locator('[data-ll-level-card="1"] [data-ll-level-action="practice"]').click();
  await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes)).toMatchObject([{mode:'practice',scope:1,ownership:{'1':[1001],'2':[2002]}}]);
  await showResults(page,'practice');
  await expect(page.getByRole('button',{name:'Continue Level 1'})).toBeVisible();
  await expect(page.locator('#ll-study-results-different-chunk')).toBeHidden();
});

test('signed-in learner can start a practice-only level without earlier study',async({page})=>{
  await mount(page,{signed:true,exerciseOnly:true});
  await expect(dailyTile(page)).toBeVisible();
  await expect(page.locator('[data-ll-level-card="2"] [data-ll-level-action="practice"]')).toBeVisible();
});

test('an answer-only prompt cannot take the place of the planned review word',async({page})=>{
  await instrumentQuiz(page);
  await mount(page,{signed:true,successful:true,untracked:true});
  await dailyTile(page).click();
  await expect(page.getByText('Could not start this activity.')).toBeVisible();
  expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
});

async function mountWithFailingSummary(page, failures, options = {}) {
  const documents = [];
  page.on('request', request => {
    if (request.isNavigationRequest() && request.frame() === page.mainFrame()) documents.push(request.url());
  });
  let release;
  const pauseSummary = new Promise(resolve => { release = resolve; });
  const requests = await mount(page,{signed:true,pauseSummary,summaryResponses:failures,...options});
  const summaries = () => requests.filter(request => request.operation === 'summary');
  return {documents,release,summaries,summaryCount:() => summaries().length};
}

const recoveredLevelDocuments = [base+'/',base+'/?ll_category_search_recovery=1'];
const expiredLevelScope = {status:410,json:{success:false,data:{code:'ll_level_scope_expired'}}};

function levelRecoveryResponse(recoveryScope) {
  return {contentType:'text/html',body:'<script type="application/json" data-ll-wordset-level-credentials>'
    + JSON.stringify({wordsetId:77,nonce:'renewed-nonce',token:'renewed-token',recoveryScope}) + '</script>'};
}

test('a stale level signature refreshes credentials and progress without navigating',async({page})=>{
  const recoveryScope = '1'.repeat(64);
  const stale = {status:403,json:{success:false,data:{code:'ll_level_scope_changed',preserve_progress:true}}};
  const updated = {json:{success:true,data:{due:4,review:dailyReview(goal('due',4,1)),levels:{}}}};
  const probe = await mountWithFailingSummary(page,[null,stale,updated],{progressMini:true,recoveryScope});
  let finishRecovery;
  const pendingRecovery = new Promise(resolve => { finishRecovery = resolve; });
  let renewals = 0;
  await page.route(recoveredLevelDocuments[1],async route => {
    if (route.request().isNavigationRequest()) return route.fallback();
    renewals++;
    await pendingRecovery;
    return route.fulfill(levelRecoveryResponse(recoveryScope));
  });
  probe.release();
  await expectDailyCount(dailyTile(page),0,2);
  const due = page.locator('[data-ll-progress-mini-due]');
  try {
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await expect.poll(() => renewals).toBe(1);
    await expect(due).toHaveText('2');
    await expect(page.locator('[data-ll-level-card="1"] [data-ll-level-action="practice"]')).toBeVisible();
    await expect(page.locator('.ll-level-state')).toHaveCount(0);
    expect(probe.summaryCount()).toBe(2);
    expect(probe.documents).toEqual([base+'/']);
  } finally {
    finishRecovery();
  }
  await expectDailyCount(dailyTile(page),1,4);
  await expect(due).toHaveText('4');
  expect(probe.summaries().map(({nonce,token}) => [nonce,token])).toEqual([
    ['nonce','scope'],['nonce','scope'],['renewed-nonce','renewed-token']
  ]);
  expect(probe.documents).toEqual([base+'/']);
  expect(renewals).toBe(1);
});

test('a different recovery scope requires a document reload without replaying with its credentials',async({page})=>{
  const probe = await mountWithFailingSummary(page,[expiredLevelScope],{recoveryScope:'1'.repeat(64)});
  let renewals = 0;
  await page.route(recoveredLevelDocuments[1],route => {
    if (route.request().isNavigationRequest()) return route.fallback();
    renewals++;
    return route.fulfill(levelRecoveryResponse('2'.repeat(64)));
  });
  probe.release();
  await expect(dailyTile(page)).toBeVisible();
  expect(probe.documents).toEqual(recoveredLevelDocuments);
  expect(probe.summaries().map(({nonce,token}) => [nonce,token])).toEqual([['nonce','scope'],['nonce','scope']]);
  expect(renewals).toBe(1);
});

test('a rejected renewal replay falls back to reloading the document once',async({page})=>{
  const recoveryScope = '1'.repeat(64);
  const probe = await mountWithFailingSummary(page,[expiredLevelScope,expiredLevelScope],{recoveryScope});
  let renewals = 0;
  await page.route(recoveredLevelDocuments[1],route => {
    if (route.request().isNavigationRequest()) return route.fallback();
    renewals++;
    return route.fulfill(levelRecoveryResponse(recoveryScope));
  });
  probe.release();
  await expect(dailyTile(page)).toBeVisible();
  expect(probe.documents).toEqual(recoveredLevelDocuments);
  expect(probe.summaries().map(({nonce,token}) => [nonce,token])).toEqual([
    ['nonce','scope'],['renewed-nonce','renewed-token'],['nonce','scope']
  ]);
  expect(renewals).toBe(1);
});

test('an expired level nonce automatically reloads the document and restores personalized activities',async({page})=>{
  const probe = await mountWithFailingSummary(page,[{status:403,contentType:'text/plain',body:'-1'}]);
  probe.release();
  await expect(dailyTile(page)).toBeVisible();
  await expect(page.getByRole('button',{name:'Reload',exact:true})).toHaveCount(0);
  expect(probe.documents).toEqual(recoveredLevelDocuments);
  await expect(page).toHaveURL(base+'/');
  expect(probe.summaryCount()).toBe(2);
});

test('progress stays visible without an error while automatic level recovery reloads the page',async({page})=>{
  const changedScope = {status:403,json:{success:false,data:{code:'ll_level_scope_changed',preserve_progress:true}}};
  const probe = await mountWithFailingSummary(page,[null,changedScope],{progressMini:true});
  const practice = page.locator('[data-ll-level-card="1"] [data-ll-level-action="practice"]');
  probe.release();
  await expect(practice).toBeVisible();
  let outgoingView;
  await page.exposeFunction('captureOutgoingLevelView',view => { outgoingView = view; });
  await page.evaluate(() => window.addEventListener('beforeunload',() => {
    // A render from the existing document must not turn an in-flight reload into a failure.
    window.dispatchEvent(new PopStateEvent('popstate',{state:history.state}));
    window.captureOutgoingLevelView({
      practice: !!document.querySelector('[data-ll-level-card="1"] [data-ll-level-action="practice"]'),
      error: !!document.querySelector('.ll-level-state'),
      retry: !!document.querySelector('.ll-level-state .ll-level-retry')
    });
  },{once:true}));
  let finishReload;
  const pendingReload = new Promise(resolve => { finishReload = resolve; });
  await page.route(recoveredLevelDocuments[1],async route => {
    await pendingReload;
    return route.fallback();
  });
  try {
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await expect.poll(() => probe.documents).toEqual(recoveredLevelDocuments);
    await expect.poll(() => outgoingView).toEqual({practice:true,error:false,retry:false});
  } finally {
    finishReload();
  }
  await expect.poll(probe.summaryCount).toBe(3);
  await expect(dailyTile(page)).toBeVisible();
  await expect(page).toHaveURL(base+'/');
});

for (const succeeds of [true, false]) {
  test(`level recovery waits for a pending profile return that ${succeeds ? 'succeeds' : 'fails'}`, async ({page}) => {
    const probe = await mountWithFailingSummary(page,[expiredLevelScope],{young:true});
    let finishSwitch;
    const pendingSwitch = new Promise(resolve => { finishSwitch = resolve; });
    let switchAction;
    await page.route(base + '/profile-switch', async route => {
      switchAction = new URLSearchParams(route.request().postData()).get('action');
      await pendingSwitch;
      return route.fulfill(succeeds ? {json:{success:true,data:{redirectUrl:base+'/parent/'}}}
        : {status:503,json:{success:false,data:{message:'Try again.'}}});
    });
    await page.route(base + '/parent/', route => route.fulfill({contentType:'text/html',body:'<h1>Parent profile</h1>'}));
    await page.evaluate(() => {
      document.body.insertAdjacentHTML('afterbegin', '<div data-family-menu data-endpoint="/profile-switch" data-nonce="nonce">'
        + '<button data-family-return>Back to parent profile</button><p data-family-status></p></div>');
      window.jQuery(document).one('ajaxComplete', () => { window.summarySettled = true; });
    });
    await page.addScriptTag({path:path.join(root,'js/family-profiles.js')});
    try {
      await page.getByRole('button',{name:'Back to parent profile'}).click();
      await expect.poll(() => switchAction).toBe('ll_tools_family_switch_to_parent');
      probe.release();
      await expect.poll(() => page.evaluate(() => window.summarySettled)).toBe(true);
      expect(probe.documents).toEqual([base+'/']);
    } finally {
      finishSwitch();
    }
    if (succeeds) {
      await expect(page.getByRole('heading',{name:'Parent profile'})).toBeVisible();
      expect(probe.documents).toEqual([base+'/',base+'/parent/']);
    } else {
      await expect.poll(() => probe.documents).toEqual(recoveredLevelDocuments);
      await expect.poll(probe.summaryCount).toBe(2);
    }
  });
}

for (const recovery of ['Retry','reconnect']) {
  test('an expired level scope remains browsable and recovers after '+recovery,async({page})=>{
    const probe = await mountWithFailingSummary(page,[expiredLevelScope,expiredLevelScope]);
    probe.release();
    await expect.poll(probe.summaryCount).toBe(2);
    const fallback = page.locator('[data-ll-level-card="1"] [data-ll-level-action="learn"]');
    const retry = page.getByRole('button',{name:labels.retry,exact:true});
    await expect(fallback).toBeVisible();
    await expect(page.getByText(labels.error,{exact:true})).toBeVisible();
    await expect(retry).toBeVisible();
    await expect(page.getByText('Reload this page to update your levels.')).toHaveCount(0);
    await expect(page.getByRole('button',{name:'Reload',exact:true})).toHaveCount(0);
    await page.getByRole('button',{name:'Browse lessons · Level 1',exact:true}).click();
    await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','level');
    await expect(page.locator('.ll-wordset-card[data-cat-id="1"]')).toBeVisible();
    expect(probe.documents).toEqual(recoveredLevelDocuments);
    await expect(page).toHaveURL(base+'/');
    expect(probe.summaryCount()).toBe(2);
    await page.getByRole('button',{name:'Back',exact:true}).click();
    await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','home');
    if (recovery === 'Retry') await retry.click();
    else await page.evaluate(()=>window.dispatchEvent(new Event('online')));
    await expect(dailyTile(page)).toBeVisible();
    await expect(page.getByText(labels.error,{exact:true})).toHaveCount(0);
    await expect(page).toHaveURL(base+'/');
    expect(probe.documents).toEqual([...recoveredLevelDocuments,recoveredLevelDocuments[1]]);
    expect(probe.summaryCount()).toBe(3);
  });
}

const deferredLevelRecoveryCases = [
  {label:'scope expiry',failure:expiredLevelScope,preserve:true},
  {label:'catalog change',failure:{status:403,json:{success:false,data:{code:'ll_level_scope_changed',preserve_progress:true}}},preserve:true},
  {label:'loss of access',failure:{status:403,json:{success:false,data:{code:'ll_level_access'}}},preserve:false}
];

for (const scenario of deferredLevelRecoveryCases) {
  test('a '+scenario.label+' during a quiz keeps progress only when safe',async({page})=>{
    const probe = await mountWithFailingSummary(page,[null,scenario.failure],{progressMini:true});
    const headerProgress = page.getByRole('link',{name:'Open progress'});
    const due = headerProgress.locator('[data-ll-progress-mini-due]');
    const first = page.locator('[data-ll-level-card="1"]');
    const practice = first.locator('[data-ll-level-action="practice"]');
    const progress = first.locator('.ll-wordset-card__progress-toggle');
    probe.release();
    await expect(practice).toBeVisible();
    await expect(progress).toHaveAttribute('aria-label', '3 Learned, 2 In progress, 5 New');
    await expect(due).toHaveText('2');
    await page.evaluate(() => {
      document.body.classList.add('ll-tools-flashcard-open');
      window.jQuery(document).one('ajaxComplete',() => { window.summarySettled = true; });
      window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}));
    });
    await expect.poll(()=>page.evaluate(()=>window.summarySettled)).toBe(true);
    expect(probe.summaryCount()).toBe(2);
    expect(probe.documents).toHaveLength(1);
    if (scenario.preserve) {
      await expect(practice).toBeVisible();
      await expect(progress).toHaveAttribute('aria-label', '3 Learned, 2 In progress, 5 New');
      await expect(due).toHaveText('2');
    } else {
      await expect(practice).toHaveCount(0);
      await expect(progress).toHaveAttribute('aria-label', 'Learned, In progress, New');
      await expect(due).toBeEmpty();
      await expect(headerProgress).not.toHaveAttribute('aria-description', 'Due for review · 2');
    }
    await expect(page.getByText('Reload this page to update your levels.')).toHaveCount(0);
    await page.evaluate(() => {
      document.body.classList.remove('ll-tools-flashcard-open');
      window.jQuery(document).trigger('lltools:flashcard-closed');
    });
    await expect.poll(()=>probe.documents).toEqual(recoveredLevelDocuments);
    await expect(practice).toBeVisible();
    await expect(due).toHaveText('2');
    await expect(page).toHaveURL(base+'/');
    expect(probe.summaryCount()).toBe(3);
  });
}

test('a partial refresh keeps known progress without reporting those rows as freshly ready',async({page})=>{
  const partial = (levels,readyLessons) => ({json:{success:true,data:{
    preparing:true,ready_lessons:readyLessons,ready_levels:Object.keys(levels).map(Number),levels
  }}});
  let release, finish;
  const next = new Promise(resolve=>{ release=resolve; });
  const complete = new Promise(resolve=>{ finish=resolve; });
  const reqs = await mount(page,{signed:true,overlap:true,progressMini:true,summaryResponses:[null,partial({},0),next,complete]});
  const due=page.locator('[data-ll-progress-mini-due]');
  const summaries = () => reqs.filter(request=>request.operation==='summary');
  const first = page.locator('[data-ll-level-card="1"]');
  const practice = first.locator('[data-ll-level-action="practice"]');
  const learned = first.locator('.ll-wordset-card__progress-segment--mastered');
  const daily = dailyTile(page);
  await expectDailyCount(daily,0,2);
  try {
    await expect(practice).toBeVisible();
    await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await expect.poll(()=>summaries().length).toBe(3);
    expect(summaries()[2].ready_levels).toBe('');
    await expect(due).toHaveText('2');
    await expect(practice).toBeVisible();
    await expect(learned).toBeVisible();
    await expectDailyGoalPending(daily);
    release(partial({2:{total:10,mastered:0,working:0,new:10,next_category_id:15,days:30}},1));
    await expect.poll(()=>summaries().length).toBe(4);
    expect(summaries()[3].ready_levels).toBe('2');
    await expectDailyGoalPending(daily);
  } finally {
    release();
    finish();
  }
  await expectDailyCount(daily,0,2);
  await expect(daily).not.toHaveClass(/is-pending/);
});

for (const view of ['level','search']) {
  test('automatic expiry recovery preserves the current '+view+' view and bookmark',async({page})=>{
    const probe = await mountWithFailingSummary(page,[expiredLevelScope]);
    const bookmark = base+'/?utm_source=bookmark#levels';
    await page.evaluate(url=>history.replaceState(history.state,'',url),bookmark);
    if (view === 'level') {
      await page.getByRole('button',{name:'Browse lessons · Level 2',exact:true}).click();
    } else {
      await page.getByRole('searchbox').fill('Everyday');
    }
    const root = page.locator('[data-ll-wordset-page]');
    await expect(root).toHaveAttribute('data-ll-level-view',view);
    probe.release();
    await expect.poll(probe.summaryCount).toBe(2);
    await expect(root).toHaveAttribute('data-ll-level-view',view);
    await expect(page).toHaveURL(bookmark);
    if (view === 'level') {
      await expect(page.locator('.ll-wordset-card[data-cat-id="15"]')).toBeVisible();
      await expect(page.locator('.ll-wordset-card[data-cat-id="1"]')).toBeHidden();
    } else {
      await expect(page.getByRole('searchbox')).toHaveValue('Everyday');
    }
    expect(probe.documents).toHaveLength(2);
  });
}

test('an expired level launch refreshes after its loading popup closes without replaying the activity',async({page})=>{
  await instrumentQuiz(page);
  const reqs = await mount(page,{signed:true,launchFailure:{status:403,json:{success:false,data:{code:'ll_level_scope_changed'}}}});
  await dailyTile(page).click();
  await expect.poll(()=>reqs.filter(request=>request.operation==='summary').length).toBe(2);
  await expect(dailyTile(page)).toBeVisible();
  await expect(page.locator('body')).not.toHaveClass(/ll-tools-flashcard-open/);
  expect(reqs.filter(request=>request.operation==='launch')).toHaveLength(1);
  expect(await page.evaluate(()=>window.launchedQuizzes)).toEqual([]);
});

for (const status of [403,500]) {
  test('an unrelated level server error ('+status+') can be retried in the current document',async({page})=>{
    // The board retries a 500 once automatically before offering manual Retry.
    const failures = Array(status === 500 ? 2 : 1).fill({status,json:{success:false,data:{code:'unrelated_error'}}});
    const probe = await mountWithFailingSummary(page,failures);
    probe.release();
    await page.getByRole('button',{name:labels.retry,exact:true}).click();
    await expect(dailyTile(page)).toBeVisible();
    expect(probe.documents).toEqual([base+'/']);
    expect(probe.summaryCount()).toBe(failures.length + 1);
  });
}

test('level Retry clears the failed state immediately and ignores duplicate clicks while waiting', async ({page}) => {
  let release;
  const blocked = new Promise(resolve => { release = resolve; });
  const probe = await mountWithFailingSummary(page, [
    {status:403,json:{success:false,data:{code:'unrelated_error'}}}, blocked
  ]);
  probe.release();
  const retry = page.getByRole('button',{name:labels.retry,exact:true});
  await retry.evaluate(button => { button.click(); button.click(); });
  try {
    await expect.poll(probe.summaryCount).toBe(2);
    await expect(retry).toBeHidden({timeout: 1500});
  } finally {
    release(null);
  }
  await expect(dailyTile(page)).toBeVisible();
  expect(probe.summaryCount()).toBe(2);
});

test('hidden tabs pause warming and refresh once when a stale catalog returns',async({page})=>{
  await page.clock.install({time:new Date('2026-11-01T09:00:00Z')});
  const reqs=await mount(page,{signed:true,prepare:true});
  const reads=()=>reqs.filter(r=>r.operation==='summary').length;
  const visibility=hidden=>page.evaluate(hidden=>{
    Object.defineProperty(document,'hidden',{configurable:true,value:hidden});
    document.dispatchEvent(new Event('visibilitychange'));
  },hidden);
  await expect.poll(reads).toBe(1);
  await visibility(true);
  await page.clock.fastForward(61000);
  expect(reads()).toBe(1);
  await visibility(false);
  await expect(dailyTile(page)).toBeVisible();
  await page.evaluate(()=>window.dispatchEvent(new Event('pageshow')));
  expect(reads()).toBe(2);
  await page.clock.fastForward(61000);
  await page.evaluate(()=>window.dispatchEvent(new Event('pageshow')));
  await expect.poll(reads).toBe(3);
  await page.waitForFunction(()=>window.jQuery.active===0);
  await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
  await expect.poll(reads).toBe(4);
});

test('level status buttons stay together and reserve a shared activity column', async ({page}) => {
  const complete = {total:1000, mastered:1000, working:0, new:0, due:601, hard:120, starred:399, practice_category_id:2};
  const next = {...complete, total:1100, new:100, due:0, hard:0, next_category_id:15, practice_category_id:15};
  await mount(page, {signed:true, summary:{levels:{1:complete, 2:next}}});
  const first = page.locator('[data-ll-level-card="1"]');
  const chips = first.locator('.ll-level-filter-toggle');
  const activity = first.locator('.ll-level-activity');
  await expect(chips).toHaveCount(3);

  for (const width of [1240, 850, 320]) {
    await page.setViewportSize({width, height:850});
    const title = await first.locator('.ll-level-title').boundingBox();
    const boxes = await Promise.all((await chips.all()).map(chip => chip.boundingBox()));
    const button = await activity.boundingBox();
    for (const box of boxes) expect(box.y).toBeCloseTo(boxes[0].y, 0);
    if (width === 320) {
      expect(boxes[0].y).toBeGreaterThanOrEqual(title.y + title.height);
      expect(button.y).toBeGreaterThanOrEqual(boxes[0].y + boxes[0].height);
    } else {
      expect(boxes[0].x).toBeGreaterThanOrEqual(title.x + title.width);
      expect(boxes[0].y + boxes[0].height / 2).toBeCloseTo(title.y + title.height / 2, 0);
      expect(button.x).toBeGreaterThanOrEqual(boxes[2].x + boxes[2].width);
      const nextButton = await page.locator('[data-ll-level-card="2"] .ll-level-activity').first().boundingBox();
      expect(nextButton.x).toBeCloseTo(button.x, 0);
      await chips.first().click();
      expect((await activity.boundingBox()).x).toBeCloseTo(button.x, 0);
      await chips.first().click();
    }
  }
});

test('opening the lesson catalog starts at the top and Back restores the overview position', async ({page}) => {
  await page.setViewportSize({width:390,height:664});
  await page.emulateMedia({reducedMotion:'reduce'});
  await mount(page,{
    groups:[
      {level:1,categoryIds:[15],contentIds:[],nextId:15},
      {level:2,categoryIds:firstLevel,contentIds:[],nextId:1}
    ]
  });
  await page.addStyleTag({content:'html {scroll-behavior:smooth} .ll-wordset-card {min-height:150px}'});
  const level = page.locator('[data-ll-level-card="2"]');
  await level.locator('.ll-level-details-toggle').click();
  const seeAll = level.getByRole('button',{name:'See all lessons · Level 2'});
  await seeAll.scrollIntoViewIfNeeded();
  const overviewScroll = await page.evaluate(() => window.scrollY);
  expect(overviewScroll).toBeGreaterThan(100);
  await seeAll.click();
  const root = page.locator('[data-ll-wordset-page]');
  await expect(root).toHaveAttribute('data-ll-level-view','level');
  await expect(page.getByRole('heading',{name:'Level 2',exact:true})).toBeInViewport();
  expect(await page.evaluate(() => window.scrollY)).toBe(0);

  await page.getByRole('button',{name:'Back',exact:true}).click();
  await expect(root).toHaveAttribute('data-ll-level-view','home');
  await expect(seeAll).toBeInViewport();
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(overviewScroll);
});

test('a level hides Games and Sort while global search still exposes both', async ({page}) => {
  await mount(page, {navigationControls:true});
  const root = page.locator('[data-ll-wordset-page]');
  const games = root.getByRole('link', {name:'Open games', exact:true});
  const sort = root.locator('[data-ll-wordset-main-sort-root]');
  const title = root.locator('.ll-wordset-menu__title');
  await expect(games).toBeVisible();
  await expect(title).toHaveCSS('margin-right', '52px');
  await root.getByRole('button', {name:'Browse lessons · Level 1', exact:true}).click();
  await expect(root).toHaveAttribute('data-ll-level-view', 'level');
  await expect(games).toBeHidden();
  await expect(sort).toBeHidden();
  await expect(title).toHaveCSS('margin-right', '0px');

  await root.getByRole('searchbox').fill('Everyday');
  await expect(root).toHaveAttribute('data-ll-level-view', 'search');
  await expect(games).toBeVisible();
  await expect(sort).toBeVisible();
  await root.getByRole('button', {name:'Back', exact:true}).click();
  await expect(root).toHaveAttribute('data-ll-level-view', 'level');
  await expect(games).toBeHidden();
  await expect(sort).toBeHidden();
});

test('an ages 5–9 level hides game shortcuts and the empty sort row', async ({page}) => {
  await page.setViewportSize({width:320, height:700});
  await mount(page, {signed:true, middle:true, navigationControls:true});
  const root = page.locator('[data-ll-wordset-page]');
  const games = root.locator('[data-ll-young-child-games]');
  await expect(games.getByRole('button', {name:'Bubble Pop'})).toBeVisible();
  await expect(games.getByRole('link', {name:'All games'})).toBeVisible();
  await root.getByRole('button', {name:'Browse lessons · Level 1', exact:true}).click();
  await expect(root).toHaveAttribute('data-ll-level-view', 'level');
  await expect(games).toBeHidden();
  await expect(root.locator('.ll-wordset-grid-tools')).toBeHidden();
  await root.getByRole('button', {name:'Back', exact:true}).click();
  await expect(root).toHaveAttribute('data-ll-level-view', 'home');
  await expect(games).toBeVisible();
});

for (const width of [390,1240]) {
  test('level checkboxes and Select all reuse the selection bar at '+width+'px',async({page})=>{
    await page.setViewportSize({width,height:850});
    await instrumentQuiz(page);
    const chunk={category_ids:[2,15],word_ids:[201,202,203,1501,1502,1503]};
    const requestLog=await mount(page,{
      signed:true,sparse:true,catalogNonce:true,selectionBar:true,
      categories:categories.map(cat=>({...cat,new_words:cat.id===15 ? 2 : 0})),
      groups:[groups[0],{...groups[1],categoryIds:[2,15]}],
      selectionPlan:{...chunk,chunks:[chunk],mode:'practice',matched_count:6,planned_count:6,chunk_count:1,truncated:false}
    });
    const level1=page.getByRole('checkbox',{name:'Select Level 1',exact:true});
    const level2=page.getByRole('checkbox',{name:'Select Level 2',exact:true});
    const bar=page.locator('[data-ll-wordset-selection-bar]');
    const selectAll=bar.getByRole('button',{name:'Select all',exact:true});
    const deselectAll=bar.getByRole('button',{name:'Deselect all',exact:true});
    const daily=dailyTile(page);
    await expect(daily).toBeVisible();
    await expect(bar).toBeHidden();
    await expect(page.getByRole('button',{name:'Select all',exact:true})).toHaveCount(0);

    await level2.press('Space');
    await expect(level2).toBeChecked();
    await expect(level1).not.toBeChecked();
    await expect(bar).toBeVisible();
    await expect(bar).toHaveCSS('position','fixed');
    const newOnly=bar.getByRole('checkbox',{name:'New words only'});
    await expect(bar.locator('.ll-wordset-selection-bar__priority-icon')).toHaveCSS('color','rgb(100, 116, 139)');
    await newOnly.press('Space');
    await expect(newOnly).toBeChecked();
    await expect(bar.locator('[data-ll-wordset-selection-text]')).toHaveText('2 words');
    await newOnly.press('Space');
    await expect(bar.locator('[data-ll-wordset-selection-text]')).toHaveText('20 words');
    await expect(selectAll).toBeInViewport();
    await selectAll.click();
    await expect(level1).toBeChecked();
    await expect(level2).toBeChecked();
    await deselectAll.click();
    await expect(level1).not.toBeChecked();
    await expect(level2).not.toBeChecked();
    await expect(bar).toBeHidden();
    await expect(page.getByRole('button',{name:'Select all',exact:true})).toHaveCount(0);

    await level2.press('Space');
    await expect(level2).toBeChecked();
    await expect(level1).not.toBeChecked();
    await expect(bar.locator('[data-ll-wordset-selection-text]')).toHaveText('20 words');
    await level1.press('Space');
    await expect(level1).toBeChecked();
    await expect(bar.locator('[data-ll-wordset-selection-text]')).toHaveText('150 words');
    await expect(deselectAll).toBeVisible();
    await expect(page.locator('.ll-wordset-card[data-cat-id="14"]')).toHaveCount(0);
    await bar.getByRole('button',{name:'Practice',exact:true}).click();
    const launchRequests=()=>requestLog.filter(r=>r.action==='ll_user_study_selection_launch_plan');
    await expect.poll(launchRequests).toHaveLength(1);
    const [launch]=launchRequests();
    expect(launch).toMatchObject({mode:'practice',criteria:'',wordset_id:'77'});
    expect(launch.requestedCategoryIds.slice().sort((a,b)=>a-b)).toEqual([...firstLevel,15]);
    await expect.poll(()=>page.evaluate(()=>window.launchedQuizzes.map(q=>[q.mode,q.categories.slice().sort()]))).toEqual([
      ['practice',['Everyday Expressions','Lesson 2']]
    ]);
    await page.evaluate(()=>window.jQuery(document).trigger('lltools:flashcard-opened',{mode:'practice'}));
    await expect(level1).not.toBeChecked();
    await expect(level2).not.toBeChecked();
    await expect(bar).toBeHidden();
  });
}

test('clearing level selection and switching to the catalog preserve category selection behavior',async({page})=>{
  await page.setViewportSize({width:390,height:850});
  await mount(page,{selectionBar:true});
  const level1=page.getByRole('checkbox',{name:'Select Level 1',exact:true});
  const bar=page.locator('[data-ll-wordset-selection-bar]');
  await level1.press('Space');
  await expect(bar).toBeVisible();
  await bar.getByRole('button',{name:'Clear selection',exact:true}).click();
  await expect(level1).not.toBeChecked();
  await expect(bar).toBeHidden();

  await level1.press('Space');
  await page.getByRole('button',{name:'Browse lessons · Level 1',exact:true}).click();
  await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view','level');
  await expect(bar).toBeHidden();
  const category=page.locator('[data-ll-wordset-select][value="1"]');
  await category.press('Space');
  await expect(bar).toBeVisible();
  await expect(bar.locator('[data-ll-wordset-selection-text]')).toHaveText('10 words');
  await bar.getByRole('button',{name:'Select all',exact:true}).click();
  await expect(bar.getByRole('button',{name:'Deselect all',exact:true})).toBeVisible();
  await expect(bar.locator('[data-ll-wordset-selection-text]')).toHaveText('140 words');
  await page.getByRole('button',{name:'Back',exact:true}).click();
  await expect(level1).not.toBeChecked();
  await expect(bar).toBeHidden();
});

test('the unlocked daily Self Check opens the exact learned-word roster', async ({page}) => {
  await instrumentQuiz(page);
  const ids = Array.from({length:20}, (_, index) => 2001 + index);
  const plan = {category_ids:[2],session_word_ids:ids,word_category_ids:Object.fromEntries(ids.map(id => [id,2]))};
  const summary = {review:dailyReview(goal('due',1,1),goal('least_recent',80,79,'mastered')),levels:{}};
  const requests = await mount(page,{signed:true,successful:true,summary,plan});
  const selfCheck = dailyTile(page,'self_check');
  await expectDailyCount(dailyTile(page,'least_recent'),79,80);
  await expect(selfCheck).toHaveCount(0);

  summary.review = dailyReview(goal('due',1,1),goal('least_recent',80,80,'mastered'),goal('self_check',20));
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
  await expectDailyCount(selfCheck,0,20);
  await selfCheck.click();
  await expect.poll(() => page.evaluate(() => window.launchedQuizzes.map(quiz => quiz.mode))).toEqual(['self-check']);
  expect(await page.evaluate(() => window.llToolsFlashcardsData.logicalSessionWordIds)).toEqual(ids);
  expect(requests.filter(req => req.operation === 'launch')).toEqual([
    expect.objectContaining({level:'0',launch_mode:'review',goal_reason:'self_check',goal_day:day})
  ]);
});

test('Gender appears before the open vocabulary goals it can advance', async ({page}) => {
  const summary = {review:dailyReview(goal('gender',10,7),goal('due',4),goal('hard',5,2),goal('starred',9,3),
    goal('least_recent',80,10,'mastered')),levels:{}};
  await mount(page,{signed:true,summary});
  const reasons = () => dailyBoard(page).locator('[data-ll-daily-goal]').evaluateAll(tiles => tiles.map(tile => tile.dataset.llDailyGoal));
  await expect.poll(reasons).toEqual(['gender','due','hard','starred','least_recent']);

  summary.review = dailyReview(goal('gender',10,10),goal('due',4,1),goal('hard',5,3),goal('starred',9,4),
    goal('least_recent',80,10,'mastered'));
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
  await expectDailyCount(dailyTile(page,'gender'),10,10);
  await expectDailyCount(dailyTile(page,'due'),1,4);
  await expectDailyCount(dailyTile(page,'hard'),3,5);
  await expectDailyCount(dailyTile(page,'starred'),4,9);
  await expect.poll(reasons).toEqual(['due','hard','starred','least_recent','gender']);
});

test('the grammar pilot opens daily practice and refreshes after credit is saved', async ({page}) => {
  await instrumentQuiz(page);
  await page.addInitScript(() => {
    window.LLGenderGrammar = {
      launch(activity, answer, close) {
        window.grammarRound = {activity, answer, close};
        return true;
      }
    };
  });
  const credit = 'll_tools_gender_grammar_daily_answer';
  const item = {wordId:2002, wordText:'A noun', gender:'feminine'};
  const grammar = {items:[item],targetWordIds:[2002],study:{action:credit,wordsetId:77,day,sessionId:'test-session',
    targets:{2002:{categoryId:2,nonce:'target-nonce'}}}};
  const summary = {review:dailyReview(goal('gender',1)),levels:{}};
  let save;
  const delay = new Promise(resolve => { save = resolve; });
  const requests = await mount(page,{signed:true,summary,genderGrammar:grammar,genderGrammarAnswer:async () => {
    await delay;
    summary.review = dailyReview(goal('gender',1,1));
  }});
  const tile = dailyTile(page,'gender');
  await expectDailyCount(tile,0,1);
  await tile.click();
  await expect.poll(() => page.evaluate(() => window.grammarRound?.activity.targetWordIds)).toEqual([2002]);
  await page.evaluate(() => {
    const round = window.grammarRound;
    round.answer(round.activity.items[0], false, 1);
    round.answer(round.activity.items[0], true, 2);
    round.close();
  });
  const expected = {action:credit,wordset_id:'77',day,session_id:'test-session',word_id:'2002',category_id:'2',nonce:'target-nonce'};
  await expect.poll(() => requests.filter(request => request.action === credit)).toEqual([
    {...expected,attempt:'1',is_correct:'0'}
  ]);
  await expectDailyCount(tile,0,1);
  expect(await page.evaluate(() => window.launchedQuizzes)).toEqual([]);
  save();
  await expectDailyCount(tile,1,1);
  expect(requests.filter(request => request.action === credit)).toEqual([
    {...expected,attempt:'1',is_correct:'0'}, {...expected,attempt:'2',is_correct:'1'}
  ]);
});
