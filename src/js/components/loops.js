// Videos in the content ([data-loop]) are moving pictures: muted, looping, and playing only while
// on screen. With motion turned off, or if the browser won't play, the still stays.
import { reduce } from '../lib/motion.js';

export function initLoops() {
  if (reduce) return;
  const watch = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
    if (isIntersecting) target.play().catch(() => {});
    else target.pause();
  }), { rootMargin: '100px 0px' });
  document.querySelectorAll('video[data-loop]').forEach((video) => watch.observe(video));
}
