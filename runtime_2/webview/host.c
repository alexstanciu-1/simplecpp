#include <webkit2/webkit2.h>
#include <stdint.h>
#include <string.h>

_Static_assert(sizeof(void *) == 8 && sizeof(gsize) == 8, "WebKitGTK 4.1 Linux LP64 target");

/* The transport queue owns only copies of values supplied by WebKit callbacks. */
struct scpp_webview_event {
    struct scpp_webview_event *next;
    int64_t kind;
    char *uri;
    char *message;
};

struct scpp_webview_signals {
    struct scpp_webview_event *first;
    struct scpp_webview_event *last;
};

static char *capture_text(const char *text) {
    if (!text) text = "";
    const size_t size = strlen(text) + 1;
    char *copy = g_try_malloc(size);
    if (copy) memcpy(copy, text, size);
    return copy;
}

void scpp_webview_host_event_drop(struct scpp_webview_event *event) {
    g_free(event->uri);
    g_free(event->message);
    g_free(event);
}

static void release_signals(gpointer data) {
    struct scpp_webview_signals *signals = data;
    while (signals->first) {
        struct scpp_webview_event *event = signals->first;
        signals->first = event->next;
        scpp_webview_host_event_drop(event);
    }
    g_free(signals);
}

static void capture_event(WebKitWebView *view, struct scpp_webview_signals *signals,
                          int64_t kind, const char *uri, const char *message) {
    struct scpp_webview_event *event = g_try_new0(struct scpp_webview_event, 1);
    if (!event) return;
    event->kind = kind;
    event->uri = capture_text(uri ? uri : webkit_web_view_get_uri(view));
    event->message = capture_text(message);
    if (!event->uri || !event->message) {
        scpp_webview_host_event_drop(event);
        return;
    }
    if (signals->last) signals->last->next = event;
    else signals->first = event;
    signals->last = event;
}

static void changed(WebKitWebView *view, WebKitLoadEvent phase, gpointer data) {
    if (phase == WEBKIT_LOAD_STARTED) capture_event(view, data, 1, NULL, NULL);
    if (phase == WEBKIT_LOAD_FINISHED) capture_event(view, data, 2, NULL, NULL);
}

static gboolean failed(WebKitWebView *view, WebKitLoadEvent phase, const char *uri, GError *error, gpointer data) {
    (void)phase;
    (void)uri;
    capture_event(view, data, 3, NULL, error->message);
    return TRUE;
}

static gboolean website_navigation(WebKitWebView *view, WebKitPolicyDecision *decision,
                                  WebKitPolicyDecisionType type, gpointer data) {
    (void)view;
    (void)data;
    if (type == WEBKIT_POLICY_DECISION_TYPE_RESPONSE) return FALSE;
    WebKitNavigationAction *action =
        webkit_navigation_policy_decision_get_navigation_action(WEBKIT_NAVIGATION_POLICY_DECISION(decision));
    const char *uri = webkit_uri_request_get_uri(webkit_navigation_action_get_request(action));
    if (type != WEBKIT_POLICY_DECISION_TYPE_NEW_WINDOW_ACTION && uri
        && (g_str_has_prefix(uri, "https://") || g_str_has_prefix(uri, "http://"))) return FALSE;
    webkit_policy_decision_ignore(decision);
    return TRUE;
}

WebKitWebView *scpp_webview_host_stage_website(void) {
    g_autoptr(WebKitWebContext) context = webkit_web_context_new_ephemeral();
    g_autoptr(WebKitUserContentManager) manager = webkit_user_content_manager_new();
    struct scpp_webview_signals *signals = g_try_new0(struct scpp_webview_signals, 1);
    if (!signals) return NULL;
    WebKitWebView *view = g_object_new(WEBKIT_TYPE_WEB_VIEW,
        "web-context", context, "user-content-manager", manager, NULL);
    if (!view) {
        g_free(signals);
        return NULL;
    }
    g_object_ref_sink(view);
    g_object_set_data_full(G_OBJECT(view), "scpp-website-signals", signals, release_signals);
    g_signal_connect(view, "load-changed", G_CALLBACK(changed), signals);
    g_signal_connect(view, "load-failed", G_CALLBACK(failed), signals);
    g_signal_connect(view, "decide-policy", G_CALLBACK(website_navigation), signals);
    return view;
}

int64_t scpp_webview_host_attach(GtkWidget *window, WebKitWebView *view) {
    if (gtk_widget_in_destruction(window) || gtk_bin_get_child(GTK_BIN(window))) return 0;
    gtk_container_add(GTK_CONTAINER(window), GTK_WIDGET(view));
    gtk_widget_show(GTK_WIDGET(view));
    return 1;
}

void scpp_webview_host_load_uri(WebKitWebView *view, const char *uri) {
    webkit_web_view_load_uri(view, uri);
}

struct scpp_webview_event *scpp_webview_host_event_take(WebKitWebView *view) {
    struct scpp_webview_signals *signals = g_object_get_data(G_OBJECT(view), "scpp-website-signals");
    struct scpp_webview_event *event = signals->first;
    if (!event) return NULL;
    signals->first = event->next;
    if (!signals->first) signals->last = NULL;
    event->next = NULL;
    return event;
}

int64_t scpp_webview_host_event_kind(const struct scpp_webview_event *event) { return event->kind; }
const char *scpp_webview_host_event_uri(const struct scpp_webview_event *event) { return event->uri; }
const char *scpp_webview_host_event_message(const struct scpp_webview_event *event) { return event->message; }

void scpp_webview_host_drop(WebKitWebView *view) {
    struct scpp_webview_signals *signals = g_object_get_data(G_OBJECT(view), "scpp-website-signals");
    g_signal_handlers_disconnect_by_data(view, signals);
    gtk_widget_destroy(GTK_WIDGET(view));
    g_object_unref(view);
}
