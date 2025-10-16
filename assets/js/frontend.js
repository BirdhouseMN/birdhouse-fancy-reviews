(() => {

  /* ------------------- SLIDER / FILMSTRIP ENGINE ------------------- */

  function initSlider(root){
    const track = root.querySelector('.bfrv-track'); if(!track) return;
    const prev = root.querySelector('.bfrv-prev');
    const next = root.querySelector('.bfrv-next');

    const wantsAutoplay = (root.dataset.autoplay === 'true');
    const interval = Math.max(1500, parseInt(root.dataset.interval||'4000',10));

    // Filmstrip flags
    const isFilmstrip = root.classList.contains('bfrv-filmstrip');
    const thumbsBar = isFilmstrip ? root.querySelector('.bfrv-thumbs') : null;
    const thumbsClickable = (root.dataset.thumbsClick === 'true' || root.dataset.thumbsClick === undefined);

    let timer = null, userInteracting = false, ioVisible = false;
    let animRAF = null, animStart = 0, animFrom = 0, animTo = 0, animating = false;
    const animDur = 380;

    const qSlides   = () => Array.from(track.querySelectorAll('.bfrv-slide'));
    const originals = () => qSlides().filter(s => !isClone(s));
    function isClone(el){ return el && el.hasAttribute('data-bfrv-clone'); }

    /* ---------- Fingerprints & helpers ---------- */

    function fingerprint(el){
      const authorEl = el.querySelector('.bfrv-author');
      const author = authorEl ? authorEl.textContent : '';
      const bodyEl = el.querySelector('.bfrv-body, .bfrv-teaser, .bfrv-text');
      const body = bodyEl ? bodyEl.textContent : '';
      return (author.replace(/\s+/g,' ').trim() + '|' + body.replace(/\s+/g,' ').trim().slice(0,60)).toLowerCase();
    }
    function fpOf(el){
      if (!el) return '';
      if (!el.dataset.bfrvFp) el.dataset.bfrvFp = fingerprint(el);
      return el.dataset.bfrvFp;
    }

    function buildLoop(){
      const base = originals(); if (base.length < 2) return false;
      qSlides().forEach(s => { if (isClone(s)) s.parentNode && s.parentNode.removeChild(s); });
      function cloneNodeDeep(s){ const c = s.cloneNode(true); c.setAttribute('data-bfrv-clone','1'); c.setAttribute('aria-hidden','true'); return c; }
      const head = base.map(cloneNodeDeep), tail = base.map(cloneNodeDeep);
      const fragHead = document.createDocumentFragment(); head.forEach(c => fragHead.appendChild(c));
      track.insertBefore(fragHead, track.firstChild);
      const fragTail = document.createDocumentFragment(); tail.forEach(c => fragTail.appendChild(c));
      track.appendChild(fragTail);
      snaplessJump(base[0]); track.setAttribute('data-bfrv-loop','1'); return true;
    }

    function closestSlide(){
      const slides = qSlides(); if (!slides.length) return null;
      let best = slides[0], bestDx = Infinity, left = track.scrollLeft;
      for (var i=0; i<slides.length; i++){ const s = slides[i]; const dx = Math.abs(s.offsetLeft - left); if (dx < bestDx){ bestDx = dx; best = s; } }
      return best;
    }

    function canonicalIndex(slide){
      const base = originals(); if (!slide || base.length === 0) return 0;
      if (!isClone(slide)) return base.indexOf(slide);
      const fpSlide = fpOf(slide);
      for (var i=0;i<base.length;i++){ if (fpOf(base[i]) === fpSlide) return i; }
      return 0;
    }

    function findNearestInstance(original){
      const slides = qSlides();
      const fp0 = fpOf(original);
      const candidates = slides.filter(s => (!isClone(s) ? s === original : fpOf(s) === fp0));
      let best = candidates[0], bestDx = Infinity, left = track.scrollLeft;
      for (var i=0;i<candidates.length;i++){ const c = candidates[i]; const dx = Math.abs(c.offsetLeft - left); if (dx < bestDx){ bestDx = dx; best = c; } }
      return best;
    }

    /* -------------------- Animation & stepping (slider) -------------- */

    function easeInOutQuad(t){ return t<0.5 ? 2*t*t : -1 + (4 - 2*t)*t; }
    function animateTo(x){
      cancelAnim(); animating = true; track.classList.add('is-animating');
      animStart = performance.now(); animFrom = track.scrollLeft; animTo = x;
      function step(now){
        const t = Math.min(1, (now - animStart) / animDur), k = easeInOutQuad(t);
        track.scrollLeft = animFrom + (animTo - animFrom) * k;
        if (t < 1) { animRAF = requestAnimationFrame(step); }
        else { cancelAnim(); track.scrollLeft = animTo; correctIfCloneImmediate(); syncThumbs(); }
      }
      animRAF = requestAnimationFrame(step);
    }
    function cancelAnim(){ if (animRAF) cancelAnimationFrame(animRAF); animRAF = null; animating = false; track.classList.remove('is-animating'); }
    function step(dir){
      const base = originals(); if (!base.length) return;
      const current = closestSlide() || base[0]; const n = base.length;
      var idx = canonicalIndex(current); idx = (idx + (dir>0?1:-1) + n) % n;
      goToIndex(idx, isFilmstrip ? 'fade' : 'slide');
    }
    function snaplessJump(target){ if (!target) return; track.classList.add('is-jumping'); track.scrollLeft = target.offsetLeft; requestAnimationFrame(function(){ track.classList.remove('is-jumping'); }); }
    function correctIfCloneImmediate(){
      const here = closestSlide(); if (!here) return;
      if (isClone(here)) { const base = originals(); const idx = canonicalIndex(here); const trueOriginal = base[idx]; snaplessJump(trueOriginal); }
    }

    var scrollEndTO = null;
    function afterScrollStop(){ clearTimeout(scrollEndTO); scrollEndTO = setTimeout(function(){ correctIfCloneImmediate(); syncThumbs(); }, 80); }
    function handleScroll(){ if (!animating) afterScrollStop(); }

    /* -------------------- Autoplay & interaction --------------------- */

    function startAutoplay(){
      if (!wantsAutoplay || !ioVisible || userInteracting) return;
      clearInterval(timer); timer = setInterval(function(){ if(!userInteracting && !animating) step(1); }, interval);
    }
    function stopAutoplay(){ clearInterval(timer); timer = null; }

    const pauseInteract = function(){ userInteracting = true; stopAutoplay(); cancelAnim(); };
    const resumeIfIdle  = function(){ userInteracting = false; startAutoplay(); };

    root.addEventListener('mouseenter', function(){ pauseInteract(); });
    root.addEventListener('mouseleave', function(){ resumeIfIdle(); });
    root.addEventListener('focusin',  function(){ pauseInteract(); });
    root.addEventListener('focusout', function(){ if (!root.contains(document.activeElement)) resumeIfIdle(); });

    root.addEventListener('pointerdown', function(e){
      const btn = e.target.closest('.bfrv-toggle-btn');
      if (btn) { pauseInteract(); e.preventDefault(); e.stopPropagation(); }
      else { pauseInteract(); }
    });

    root.addEventListener('click', function(e){
      const btn = e.target.closest('.bfrv-toggle-btn'); if (!btn) return;
      e.preventDefault(); e.stopPropagation(); pauseInteract();
      const clickedSlide = btn.closest('.bfrv-slide'); if (!clickedSlide) return;
      const base = originals(); var idx = canonicalIndex(clickedSlide);
      // Toggle across clones for the same logical slide
      const fp = fpOf(base[idx]);
      const slides = qSlides();
      const srcChecked = !!(clickedSlide.querySelector('.bfrv-tchk') && clickedSlide.querySelector('.bfrv-tchk').checked);
      for (var i=0;i<slides.length;i++){
        const s = slides[i];
        if (fpOf(s) === fp){
          const inp = s.querySelector('.bfrv-tchk');
          if (inp) inp.checked = !srcChecked;
        }
      }
      btn.focus({ preventScroll: true });
    });

    prev && prev.addEventListener('click', function(){ pauseInteract(); step(-1); });
    next && next.addEventListener('click', function(){ pauseInteract(); step(1);  });

    track.addEventListener('scroll', handleScroll);
    window.addEventListener('blur',  stopAutoplay);
    window.addEventListener('focus', startAutoplay);

    const io = ('IntersectionObserver' in window) ? new IntersectionObserver(function(entries){
      ioVisible = entries.some(function(e){ return e.isIntersecting && e.intersectionRatio >= 0.5; });
      if (ioVisible) startAutoplay(); else stopAutoplay();
    }, { threshold: [0, 0.5, 1] }) : null;
    if (io) io.observe(root);

    var resizeTO = null;
    window.addEventListener('resize', function(){ clearTimeout(resizeTO); resizeTO = setTimeout(function(){ correctIfCloneImmediate(); }, 120); });

    /* ------------------------ Filmstrip fade swap -------------------- */

    function goToIndex(idx, mode){
      const base = originals(); if (!base.length) return;
      idx = Math.max(0, Math.min(base.length - 1, idx));
      const targetOriginal = base[idx];
      const target = findNearestInstance(targetOriginal);

      if (mode === 'fade' && isFilmstrip){
        fadeSwap(target);
      } else {
        animateTo(target.offsetLeft);
      }
    }

    function fadeSwap(targetSlide){
      // Fade out current card, jump, fade in target card
      const current = closestSlide(); if (!current) return;
      const currentCard = current.querySelector('.bfrv-card');
      const targetCard  = targetSlide.querySelector('.bfrv-card');

      if (currentCard) currentCard.classList.add('is-fade-out');

      setTimeout(function(){
        snaplessJump(targetSlide);
        if (currentCard) currentCard.classList.remove('is-fade-out');
        if (targetCard)  targetCard.classList.add('is-fade-in');

        // Clean up after fade-in, and sync thumbs
        setTimeout(function(){
          if (targetCard) targetCard.classList.remove('is-fade-in');
          correctIfCloneImmediate();
          syncThumbs();
        }, 260);
      }, 180);
    }

    /* ------------------------ Filmstrip thumbs ----------------------- */

    function syncThumbs(){
      if (!isFilmstrip || !thumbsBar) return;
      const base = originals(); if (!base.length) return;
      const current = closestSlide() || base[0];
      const idx = canonicalIndex(current);
      const thumbs = Array.from(thumbsBar.querySelectorAll('.bfrv-thumb'));

      // Hide current slide's thumb so the strip shows "upcoming" only
      for (var i=0;i<thumbs.length;i++){
        thumbs[i].style.display = '';
        thumbs[i].classList.remove('is-active');
        thumbs[i].removeAttribute('aria-current');
        thumbs[i].setAttribute('aria-selected','false');
      }
      if (thumbs[idx]) {
        thumbs[idx].style.display = 'none';
        thumbs[idx].classList.add('is-active');
        thumbs[idx].setAttribute('aria-current','true');
        thumbs[idx].setAttribute('aria-selected','true');
      }

      // Scroll the strip so the NEXT thumb is the left-most (queue effect)
      var nextIndex = (idx + 1) % base.length;
      const t = thumbs[nextIndex];
      if (t) {
        const tb = thumbsBar;
        const left = t.offsetLeft;
        tb.scrollTo({ left: Math.max(0, left - 8), behavior: 'smooth' });
      }
    }

    function bindThumbClicks(){
      if (!isFilmstrip || !thumbsBar || !thumbsClickable) return;
      const base = originals();
      const thumbs = Array.from(thumbsBar.querySelectorAll('.bfrv-thumb'));
      thumbs.forEach(function(btn, i){
        btn.addEventListener('click', function(){
          pauseInteract();
          const targetOriginal = base[i]; if (!targetOriginal) return;
          const target = findNearestInstance(targetOriginal);
          goToIndex(i, 'fade');
        });
      });
    }

    // init
    buildLoop(); startAutoplay();
    bindThumbClicks(); syncThumbs();
  }

  document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.bfrv-slider, .bfrv-filmstrip').forEach(initSlider);
  });


  /* ------------------- GRID PAGINATION (TILES) ------------------- */

  function initPagination(root){
    const items = Array.from(root.querySelectorAll('.bfrv-item'));
    const pageSize = parseInt(root.dataset.pageSize, 10) || 6;
    let currentPage = 1;
    const totalPages = Math.ceil(items.length / pageSize);

    if (totalPages <= 1) return;
    const nav = document.createElement('nav');
    nav.className = 'bfrv-pagination-nav';
    nav.setAttribute('aria-label', 'Reviews pagination');

    function renderPage(page){
      currentPage = page;
      items.forEach(function(item, idx){
        const pageIndex = Math.floor(idx / pageSize) + 1;
        item.style.display = (pageIndex === currentPage) ? '' : 'none';
      });
      nav.querySelectorAll('button[data-page]').forEach(function(btn){
        const p = parseInt(btn.dataset.page, 10);
        btn.disabled = p === currentPage;
        btn.setAttribute('aria-current', p === currentPage ? 'page' : 'false');
      });
      root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    for (let i = 1; i <= totalPages; i++) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.dataset.page = i;
      btn.textContent = i;
      btn.addEventListener('click', function(){ renderPage(i); });
      nav.appendChild(btn);
    }

    root.after(nav);
    renderPage(1);
  }

  document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.bfrv-list[data-bfrv-pagination]').forEach(initPagination);
  });

})();
