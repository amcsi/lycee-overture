import * as Sentry from "@sentry/vue";
import { listArticles } from "../../api/endpoints/articles";

const INTERACTION_EVENTS = ["pointerdown", "keydown", "touchstart", "wheel"];

/**
 * Reports a failure to load the articles from the blog.
 *
 * Bots that block requests to other hosts hit network errors on every page load, so network errors
 * are only reported once the visitor interacts with the page, which bots practically never do.
 * HTTP error responses mean the blog itself is broken, so those are reported straight away.
 */
function reportLoadError(error) {
  const report = () => Sentry.captureException(error, { tags: { feature: "articles" } });
  if (error.response) {
    report();
    return;
  }

  const onInteraction = () => {
    INTERACTION_EVENTS.forEach((type) => window.removeEventListener(type, onInteraction, true));
    report();
  };
  INTERACTION_EVENTS.forEach((type) =>
    window.addEventListener(type, onInteraction, { capture: true, passive: true }),
  );
}

export default {
  namespaced: true,
  state: {
    articles: undefined,
    loadFailed: false,
  },
  mutations: {
    SET_ARTICLES(state, articles) {
      state.articles = articles;
    },
    SET_LOAD_FAILED(state, loadFailed) {
      state.loadFailed = loadFailed;
    },
  },
  actions: {
    async loadArticles({ commit }, limit) {
      commit("SET_LOAD_FAILED", false);
      commit("SET_ARTICLES", null);
      try {
        const articles = await listArticles(limit);
        commit("SET_ARTICLES", articles || undefined);
      } catch (error) {
        commit("SET_ARTICLES", undefined);
        commit("SET_LOAD_FAILED", true);
        reportLoadError(error);
      }
    },
  },
};
