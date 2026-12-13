/**
 * Buddy/dive-master signature capture — draw on a canvas, or type a name
 * rendered in a signature-style face; either way the result is saved into
 * a hidden input as a PNG data URL right before the form submits, matching
 * how most mobile dive-log apps store a sign-off as an image.
 */
(function () {
  function initPad(root) {
    const canvas = root.querySelector('canvas.signature-canvas');
    const ctx = canvas.getContext('2d');
    const hiddenInput = root.querySelector('input.signature-data');
    const nameInput = root.querySelector('input.signer-name');
    const modeRadios = root.querySelectorAll('input[type="radio"][data-signature-mode]');
    const clearBtn = root.querySelector('.signature-clear');
    const form = root.tagName === 'FORM' ? root : root.closest('form');

    let drawing = false;
    let hasDrawing = false;
    let mode = 'draw';

    function styleCtx() {
      ctx.strokeStyle = '#0b2530';
      ctx.lineWidth = 2;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
    }

    function resizeCanvas() {
      const ratio = window.devicePixelRatio || 1;
      const rect = canvas.getBoundingClientRect();
      canvas.width = rect.width * ratio;
      canvas.height = rect.height * ratio;
      ctx.scale(ratio, ratio);
      styleCtx();
    }

    function clearCanvas() {
      ctx.save();
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      ctx.restore();
      hasDrawing = false;
    }

    function pointFromEvent(e) {
      const rect = canvas.getBoundingClientRect();
      const point = e.touches && e.touches.length ? e.touches[0] : e;
      return { x: point.clientX - rect.left, y: point.clientY - rect.top };
    }

    function start(e) {
      if (mode !== 'draw') return;
      drawing = true;
      hasDrawing = true;
      const p = pointFromEvent(e);
      ctx.beginPath();
      ctx.moveTo(p.x, p.y);
      e.preventDefault();
    }
    function move(e) {
      if (!drawing) return;
      const p = pointFromEvent(e);
      ctx.lineTo(p.x, p.y);
      ctx.stroke();
      e.preventDefault();
    }
    function stop() { drawing = false; }

    function renderTypedSignature() {
      const name = nameInput.value.trim();
      clearCanvas();
      if (name === '') return;
      const rect = canvas.getBoundingClientRect();
      ctx.font = '34px "Caveat", cursive';
      ctx.fillStyle = '#0b2530';
      ctx.textBaseline = 'middle';
      ctx.fillText(name, 14, rect.height / 2);
      hasDrawing = true;
    }

    canvas.addEventListener('mousedown', start);
    canvas.addEventListener('mousemove', move);
    window.addEventListener('mouseup', stop);
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove', move, { passive: false });
    canvas.addEventListener('touchend', stop);

    if (clearBtn) {
      clearBtn.addEventListener('click', function (e) {
        e.preventDefault();
        clearCanvas();
        if (mode === 'type') nameInput.value = '';
      });
    }

    modeRadios.forEach(function (radio) {
      radio.addEventListener('change', function () {
        mode = radio.value;
        canvas.style.cursor = mode === 'draw' ? 'crosshair' : 'default';
        clearCanvas();
        if (mode === 'type') renderTypedSignature();
      });
    });

    if (nameInput) {
      nameInput.addEventListener('input', function () {
        if (mode === 'type') renderTypedSignature();
      });
    }

    resizeCanvas();
    styleCtx();
    canvas.style.cursor = 'crosshair';

    if (form) {
      form.addEventListener('submit', function (e) {
        if (mode === 'type') renderTypedSignature();
        if (!hasDrawing) {
          e.preventDefault();
          window.alert(mode === 'draw' ? 'Please draw a signature first.' : 'Please type a name first.');
          return;
        }
        hiddenInput.value = canvas.toDataURL('image/png');
      });
    }
  }

  document.querySelectorAll('.signature-pad').forEach(initPad);
})();
