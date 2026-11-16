// Identity-neutral contract. No HTML injection, remote calls, or auto-actions.
export function mountGuide(host, {id, title, text, target, preferences}) {
  if (!/^[a-z0-9-]+$/.test(id)) throw new Error('Stable guide id required');
  const destination = host.ownerDocument.getElementById(target);
  if (!destination) throw new Error('Existing local action required');
  const key = `sitecritter-guide:v1:${id}`;
  let dismissed = false;
  try { dismissed = preferences?.getItem(key) === 'dismissed'; } catch {}
  const document = host.ownerDocument;
  const panel = document.createElement('aside');
  panel.setAttribute('aria-label', title);
  const heading = document.createElement('h2'); heading.textContent = title;
  const copy = document.createElement('p'); copy.textContent = text;
  const action = document.createElement('a'); action.href = `#${target}`; action.textContent = 'Go to the next step';
  action.addEventListener('click', () => destination.focus());
  const dismiss = document.createElement('button'); dismiss.type = 'button'; dismiss.textContent = 'Hide this tip';
  const restore = document.createElement('button'); restore.type = 'button'; restore.textContent = 'Show this tip';
  function visibility(hidden) { panel.hidden = hidden; restore.hidden = !hidden; }
  dismiss.addEventListener('click', () => {
    visibility(true); try { preferences?.setItem(key, 'dismissed'); } catch {}
    restore.focus();
  });
  restore.addEventListener('click', () => {
    try { preferences?.removeItem(key); } catch {}
    visibility(false); dismiss.focus();
  });
  panel.append(heading, copy, action, dismiss); host.append(panel, restore); visibility(dismissed);
  return {destroy() {panel.remove(); restore.remove();}};
}
