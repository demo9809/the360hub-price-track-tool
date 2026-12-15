/* The360Hub Price Desk: small interaction helpers on top of Alpine.js. No build step needed. */
document.addEventListener('alpine:init', function () {
  var money = function (n) {
    return (isFinite(n) ? n : 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  /* Live profit check next to the price field. Same formula the server uses. */
  Alpine.data('pricer', function (cfg) {
    return {
      price: Number(cfg.price).toFixed(2),
      cfg: cfg,
      num: function () { var n = parseFloat(this.price); return isNaN(n) ? 0 : n; },
      net: function () { return this.num() / (1 + cfg.vat); },
      fee: function () { return this.num() * cfg.fee + cfg.feeFixed; },
      profit: function () { return this.net() - cfg.cost - this.fee(); },
      margin: function () { var n = this.net(); return n > 0 ? this.profit() / n : 0; },
      vsNow: function () { return cfg.current > 0 ? (this.num() - cfg.current) / cfg.current : 0; },
      belowMin: function () { return cfg.min !== null && this.num() > 0 && this.num() < cfg.min; },
      losing: function () { return this.num() > 0 && this.profit() < 0; },
      fmt: money,
      pct: function (v) { return (v >= 0 ? '+' : '') + (v * 100).toFixed(1) + '%'; },
      nudge: function (d) { this.price = Math.max(0, this.num() + d).toFixed(2); },
      set: function (v) { if (v !== null && v !== undefined) this.price = parseFloat(v).toFixed(2); }
    };
  });

  /* Command palette: jump to a product or a page. */
  Alpine.data('palette', function (pages, url) {
    return {
      open: false, q: '', items: [], i: 0, timer: null, pages: pages,
      show: function () { this.open = true; this.q = ''; this.find(); var self = this; this.$nextTick(function () { self.$refs.q.focus(); }); },
      hide: function () { this.open = false; },
      find: function () {
        var self = this, term = this.q.trim().toLowerCase();
        var pg = this.pages.filter(function (p) { return !term || p.label.toLowerCase().indexOf(term) !== -1; }).slice(0, 6);
        this.items = pg.map(function (p) { return { label: p.label, sub: 'Page', href: p.href }; });
        this.i = 0;
        clearTimeout(this.timer);
        if (!term) { return; }
        this.timer = setTimeout(function () {
          fetch(url + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : { products: [] }; })
            .then(function (d) {
              if (self.q.trim().toLowerCase() !== term) return;
              var prods = d.products.map(function (p) { return { label: p.name, sub: [p.category, p.sku].filter(Boolean).join(' / ') || 'Product', href: p.url }; });
              self.items = prods.concat(self.items);
              self.i = 0;
            }).catch(function () {});
        }, 120);
      },
      move: function (d) { if (!this.items.length) return; this.i = (this.i + d + this.items.length) % this.items.length; },
      go: function () { var it = this.items[this.i]; if (it) window.location = it.href; }
    };
  });

  /* The "Check prices now" run: asks the server for one round at a time so no site is hit too fast. */
  Alpine.data('checkNow', function (url) {
    return {
      url: url, running: false, finished: false, stopped: false, text: '', count: '', pct: null, did: 0,
      async start() {
        var self = this, token = document.querySelector('meta[name=csrf-token]').content;
        this.running = true; this.finished = false; this.stopped = false; this.pct = null; this.count = ''; this.text = 'Starting...'; this.did = 0;
        this.$refs.dlg.showModal();
        var st = {}, ok = 0, bad = 0;
        while (!this.stopped) {
          var t0 = Date.now(), r;
          try {
            var res = await fetch(this.url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(st) });
            if (res.status === 419) { this.text = 'This page was open too long. Reload it and try again.'; break; }
            if (res.status === 403) { this.text = 'Your role is not allowed to run checks.'; break; }
            if (!res.ok) { this.text = 'The server had a problem (code ' + res.status + '). Try again in a minute.'; break; }
            r = await res.json();
          } catch (e) { this.text = 'Could not reach the server. Check your connection and try again.'; break; }
          st = { since: r.since, total: r.total }; ok += r.ok; bad += r.failed;
          if (r.total === 0) { this.text = 'Nothing to check yet. Add competitor links to your products first.'; break; }
          var n = r.total - r.remaining;
          this.pct = Math.round(n / r.total * 100); this.did = n;
          this.count = n + ' of ' + r.total + ' links' + (bad ? ', ' + bad + ' could not be read' : '');
          this.text = r.finished ? 'Finished.' : 'Working through your competitor links...';
          if (r.finished) break;
          await new Promise(function (res2) { setTimeout(res2, Math.max(500, r.wait * 1000 - (Date.now() - t0))); });
        }
        this.running = false; this.finished = true;
        if (this.stopped) this.text = 'Stopped. Prices already checked are saved.';
      },
      stop: function () { this.stopped = true; },
      done: function () { this.$refs.dlg.close(); window.location.reload(); },
      closed: function () { this.stopped = true; if (this.did > 0) window.location.reload(); }
    };
  });
});
