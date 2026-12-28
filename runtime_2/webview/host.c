#include <webkit2/webkit2.h>
#include <stdint.h>

_Static_assert(sizeof(void *) == 8 && sizeof(gsize) == 8, "WebKitGTK 4.1 Linux LP64 target");

/* The authored state owns the parent window and decides when to replace its page.
 * This boundary only creates an unprivileged view with a fresh toolkit context. */
WebKitWebView *scpp_webview_host_create_website(GtkWidget *window) {
    if (gtk_widget_in_destruction(window) || gtk_bin_get_child(GTK_BIN(window))) return NULL;
    g_autoptr(WebKitWebContext) context = webkit_web_context_new_ephemeral();
    g_autoptr(WebKitUserContentManager) manager = webkit_user_content_manager_new();
    WebKitWebView *view = g_object_new(WEBKIT_TYPE_WEB_VIEW,
        "web-context", context, "user-content-manager", manager, NULL);
    if (!view) return NULL;
    g_object_ref_sink(view);
    gtk_container_add(GTK_CONTAINER(window), GTK_WIDGET(view));
    gtk_widget_show(GTK_WIDGET(view));
    return view;
}

/* The authored state validates the URI and its website mode before calling this. */
void scpp_webview_host_load_uri(WebKitWebView *view, const char *uri) {
    webkit_web_view_load_uri(view, uri);
}

void scpp_webview_host_drop(WebKitWebView *view) {
    gtk_widget_destroy(GTK_WIDGET(view));
    g_object_unref(view);
}
