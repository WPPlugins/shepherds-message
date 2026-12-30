/*
 * Shepherd's Message for WordPress: the sermon page's footer script.
 *
 * It counts the visit and a play of the audio from the visitor's browser, and
 * lets the audio player step aside for the video once the service's player is
 * running. The page sets window.shepmsgPlayer just before this file runs
 * (includes/player.php). It loads nothing.
 */
(() => {
  const cfg = window.shepmsgPlayer || {};
  if (!cfg.base || !cfg.key) return;

  // cfg.visit is the sermon whose visit and plays this page counts, or "" for
  // a page that counts neither.
  const count = (what) => {
    if (!cfg.visit || !window.fetch) return;
    const url = `${cfg.base}/v1/sermons/${encodeURIComponent(cfg.visit)}/${what}`;
    try {
      fetch(`${url}?key=${encodeURIComponent(cfg.key)}`, {
        method: "POST",
        credentials: "omit",
        keepalive: true,
      }).catch(() => {});
    } catch (_err) {
      // A browser that refuses the request still shows the page.
    }
  };
  count("visits");

  const video = document.querySelector("sm-video[data-shepmsg-video]");
  const audio = document.querySelector("audio.sm-audio");

  // One play per page view, whichever of the two starts first (#2998). The
  // widget counts the video's itself, and asks first with a cancelable
  // sm:play, so a page that has already counted the audio refuses it.
  let counted = false;
  if (audio) {
    const heard = () => {
      if (counted) return;
      counted = true;
      count("plays");
    };
    audio.addEventListener("play", heard);
    // A press before this script ran has no event left to hear.
    if (!audio.paused || audio.played.length > 0) heard();
  }
  if (video) {
    video.addEventListener("sm:play", (event) => {
      if (counted) event.preventDefault();
      counted = true;
    });
  }

  if (!video || !audio || !window.customElements) return;

  // The two never sound together: whichever starts pauses the other. The
  // video's pause() is there only once the widget runs, and until then it has
  // nothing playing.
  let started = false;
  audio.addEventListener("play", () => {
    started = true;
    if (video.pause) video.pause();
  });
  video.addEventListener("play", () => audio.pause());

  // The audio player stays until the service's player is running, stays for a
  // visitor who has started it, because hiding it takes away the controls of a
  // recording that goes on sounding (#3072), and comes back when the sermon has
  // no video after all or it cannot play here.
  let back = false;
  const fallback = () => {
    back = true;
    video.remove();
    audio.hidden = false;
  };
  video.addEventListener("sm:novideo", fallback);
  video.addEventListener("sm:error", fallback);
  customElements.whenDefined("sm-video").then(() => {
    // A press before this script ran shows only on the element itself.
    const heard = started || !audio.paused || audio.played.length > 0;
    if (!back && !heard) audio.hidden = true;
  });
})();
