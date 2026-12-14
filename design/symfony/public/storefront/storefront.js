(() => {
  const store = document.querySelector('[data-aw-store]');
  if (!store) return;

  const grid = store.querySelector('[data-aw-grid]');
  const sort = store.querySelector('[data-aw-sort]');
  const dialog = store.querySelector('[data-aw-dialog]');
  const title = store.querySelector('[data-aw-dialog-title]');
  const content = store.querySelector('[data-aw-dialog-content]');
  const cards = [...grid.querySelectorAll('[data-aw-product]')].map((card) => ({
    card,
    id: card.dataset.awProduct,
    category: card.dataset.category,
    categoryLabel: card.querySelector('[data-aw-product-category]').textContent,
    order: Number(card.dataset.order),
    price: Number(card.dataset.price),
    name: card.querySelector('[data-aw-name]').textContent,
    detail: card.querySelector('[data-aw-detail]').textContent,
    description: card.querySelector('[data-aw-description]').textContent,
  }));
  const bag = new Map();
  const currency = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', minimumFractionDigits: 0, maximumFractionDigits: 2 });
  const money = (cents) => cents % 100 === 0 ? currency.format(cents / 100) : (cents / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD' });
  let category = 'all';
  let trigger;

  function element(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = className;
    if (tag === 'button') node.type = 'button';
    return node;
  }

  function updateCatalog() {
    const mode = sort.value;
    const compare = (a, b) => ({
      low: a.price - b.price,
      high: b.price - a.price,
    }[mode] || a.order - b.order);
    let total = 0;
    for (const product of [...cards].sort(compare)) {
      const visible = category === 'all' || category === product.category;
      product.card.hidden = !visible;
      if (visible) total += 1;
      grid.append(product.card);
    }
    store.querySelector('[data-aw-total]').textContent = `${total} ${total === 1 ? 'instrument' : 'instruments'}`;
    store.querySelector('[data-aw-empty]').hidden = total > 0;
    store.querySelectorAll('button[data-aw-category]').forEach((button) => {
      button.setAttribute('aria-pressed', String(button.dataset.awCategory === category));
    });
  }

  function updateBagCount() {
    const count = [...bag.values()].reduce((sum, quantity) => sum + quantity, 0);
    store.querySelector('[data-aw-bag-count]').textContent = count;
    store.querySelector('[data-aw-open="bag"]').setAttribute('aria-label', `Open bag, ${count} ${count === 1 ? 'item' : 'items'}`);
  }

  function setPanel(label, activator) {
    if (!dialog.open) {
      trigger = activator;
      dialog.showModal();
    }
    title.textContent = label;
    content.replaceChildren();
  }

  function renderBag(activator, previous) {
    setPanel('Your bag', activator);
    updateBagCount();
    const list = element('ul');
    let subtotal = 0;
    let quantityFocus;

    for (const product of cards) {
      const quantity = bag.get(product.id);
      if (!quantity) continue;
      subtotal += product.price * quantity;
      const row = element('li', '', 'aw-bag-row');
      const text = element('div');
      text.append(element('strong', product.name), element('div', `${money(product.price)} each`, 'aw-muted'));
      const controls = element('div', '', 'aw-quantity');
      const control = (delta, symbol) => {
        const button = element('button', symbol);
        button.setAttribute('aria-label', `${delta < 0 ? 'Remove' : 'Add'} one ${product.name}`);
        button.addEventListener('click', () => {
          if (quantity + delta > 0) bag.set(product.id, quantity + delta);
          else bag.delete(product.id);
          renderBag(undefined, { id: product.id, delta });
        });
        if (previous?.id === product.id && previous.delta === delta) quantityFocus = button;
        return button;
      };
      controls.append(control(-1, '−'), element('span', String(quantity)), control(1, '+'));
      row.append(text, controls);
      list.append(row);
    }

    if (bag.size) {
      const total = element('div', '', 'aw-dialog-actions');
      total.append(element('strong', 'Subtotal'), element('strong', money(subtotal)));
      content.append(list, total);
    } else {
      content.append(element('p', 'Your bag is empty.'));
    }
    content.append(element('p', 'This is a demo bag. Items are kept only while this page is open, and checkout is not available.', 'aw-muted'));
    (quantityFocus ?? title).focus();
  }

  function showProduct(product, activator) {
    setPanel(product.name, activator);
    const media = product.card.querySelector('.aw-product-media').cloneNode(true);
    const image = media.querySelector('img');
    if (image) watchImage(image);
    const add = element('button', 'Add to bag', 'aw-primary');
    add.addEventListener('click', () => {
      bag.set(product.id, (bag.get(product.id) ?? 0) + 1);
      renderBag();
    });
    const actions = element('div', '', 'aw-dialog-actions');
    actions.append(element('strong', money(product.price)), add);
    content.append(media, element('p', `${product.categoryLabel} · ${product.detail}`, 'aw-muted'), element('p', product.description), actions);
    title.focus();
  }

  function showSearch(activator) {
    setPanel('Find an instrument', activator);
    const field = element('input');
    field.type = 'search';
    field.placeholder = 'Try clarinet or woodwind';
    field.setAttribute('aria-label', 'Search the catalogue');
    const list = element('ul');
    const status = element('p', '', 'aw-muted');
    status.setAttribute('role', 'status');
    function updateResults() {
      const term = field.value.trim().toLowerCase();
      const results = cards.filter(({ name, category, detail }) => `${name} ${category} ${detail}`.toLowerCase().includes(term));
      list.replaceChildren(...results.map((product) => {
        const button = element('button', '', 'aw-search-result');
        button.append(element('span', product.name), element('span', money(product.price)));
        button.addEventListener('click', () => showProduct(product));
        const row = element('li');
        row.append(button);
        return row;
      }));
      status.textContent = results.length ? '' : 'No instruments match that search.';
    }
    field.addEventListener('input', updateResults);
    content.append(field, list, status);
    updateResults();
    field.focus();
  }

  function watchImage(img, caption) {
    const fallback = () => {
      img.hidden = true;
      if (caption) caption.textContent = 'Aperture Winds';
    };
    img.addEventListener('error', fallback, { once: true });
    if (img.complete && img.naturalWidth === 0) fallback();
  }

  for (const product of cards) watchImage(product.card.querySelector('img'));
  watchImage(store.querySelector('.aw-hero-media img'), store.querySelector('.aw-hero-media figcaption'));
  sort.addEventListener('change', updateCatalog);
  store.addEventListener('click', (event) => {
    const target = event.target.closest('button, a');
    if (!target || !store.contains(target)) return;
    if (target.dataset.awCategory) {
      category = target.dataset.awCategory;
      updateCatalog();
    }
    if (target.hasAttribute('data-aw-close')) dialog.close();
    if (target.dataset.awOpen === 'search') showSearch(target);
    if (target.dataset.awOpen === 'bag') renderBag(target);
    if (target.dataset.awOpen === 'product') {
      const product = cards.find(({ card }) => card.contains(target));
      if (product) showProduct(product, target);
    }
  });
  dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
  dialog.addEventListener('close', () => trigger?.focus());
  updateCatalog();
  store.classList.add('aw-enhanced');
  store.querySelectorAll('[data-aw-enhance]').forEach((node) => { node.hidden = false; });
})();
