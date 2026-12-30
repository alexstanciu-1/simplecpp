#include <gtk/gtk.h>
#include <pthread.h>
#include <stdint.h>
#include <stdlib.h>

_Static_assert(sizeof(void *) == 8 && sizeof(gsize) == 8, "GTK 3 Linux LP64 target");
_Static_assert(sizeof(gint) == 4 && sizeof(gboolean) == 4, "GTK 3 scalar widths");

static pthread_mutex_t init_lock = PTHREAD_MUTEX_INITIALIZER;
static gboolean claimed;
static _Thread_local gboolean owner;
static _Thread_local int64_t event_order;

struct scpp_ui_widget {
    GtkWidget *widget;
    int64_t closed_at;
};

int64_t scpp_ui_host_initialize(void) {
    if (owner) return 1;
    if (pthread_mutex_lock(&init_lock) != 0) return 0;
    if (!claimed && gtk_init_check(NULL, NULL)) {
        claimed = TRUE;
        owner = TRUE;
    }
    (void)pthread_mutex_unlock(&init_lock);
    return owner;
}

int64_t scpp_ui_host_owner(void) {
    return owner;
}

void scpp_ui_host_require_owner(void) {
    if (!owner) abort();
}

int64_t scpp_ui_host_event_order(void) {
    scpp_ui_host_require_owner();
    if (event_order == INT64_MAX) abort();
    return ++event_order;
}

static void window_destroyed(GtkWidget *widget, gpointer context) {
    (void)widget;
    struct scpp_ui_widget *window = context;
    window->closed_at = scpp_ui_host_event_order();
}

int64_t scpp_ui_host_title_valid(const char *title, int64_t size) {
    return size >= 0 && g_utf8_validate(title, (gssize)size, NULL);
}

struct scpp_ui_widget *scpp_ui_host_window(const char *title, int64_t width, int64_t height) {
    scpp_ui_host_require_owner();
    struct scpp_ui_widget *window = calloc(1, sizeof(*window));
    if (!window) return NULL;
    window->widget = gtk_window_new(GTK_WINDOW_TOPLEVEL);
    if (!window->widget) {
        free(window);
        return NULL;
    }
    g_object_ref(window->widget);
    gtk_window_set_title(GTK_WINDOW(window->widget), title);
    gtk_window_set_default_size(GTK_WINDOW(window->widget), (gint)width, (gint)height);
    g_signal_connect(window->widget, "destroy", G_CALLBACK(window_destroyed), window);
    return window;
}

void scpp_ui_host_show(struct scpp_ui_widget *window) {
    scpp_ui_host_require_owner();
    gtk_widget_show_all(window->widget);
}

void scpp_ui_host_close(struct scpp_ui_widget *window) {
    scpp_ui_host_require_owner();
    if (!window->closed_at) gtk_widget_destroy(window->widget);
}

int64_t scpp_ui_host_closed_at(const struct scpp_ui_widget *window) {
    scpp_ui_host_require_owner();
    return window->closed_at;
}

void scpp_ui_host_drop(struct scpp_ui_widget *window) {
    scpp_ui_host_require_owner();
    g_signal_handlers_disconnect_by_data(window->widget, window);
    if (!window->closed_at) gtk_widget_destroy(window->widget);
    g_object_unref(window->widget);
    free(window);
}

void scpp_ui_host_poll(void) {
    scpp_ui_host_require_owner();
    (void)g_main_context_iteration(NULL, FALSE);
}

/* The private Webview proof can attach only while this authored window is live. */
GtkWidget *scpp_ui_host_native_window(struct scpp_ui_widget *window) {
    scpp_ui_host_require_owner();
    return window && !window->closed_at ? window->widget : NULL;
}
