/* Host callbacks retain only native observations. Runtime 2 owns public events and reply tickets. */
#import <AppKit/AppKit.h>
#import <WebKit/WebKit.h>
#include <fcntl.h>
#include <limits.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>
#include <sys/stat.h>
#include <unistd.h>

extern NSWindow *scpp_ui_host_native_window(void *);
extern int64_t scpp_ui_host_event_order(void);
extern void scpp_ui_host_require_owner(void);

static NSString *const startURL = @"scpp-app://app/index.html";
static NSString *const policy = @"default-src 'self'; script-src 'self' 'unsafe-inline'; "
    "style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-src 'none'; "
    "object-src 'none'; base-uri 'none'; form-action 'none'";
static NSString *const bridge =
    @"(()=>{const pending=new Map();let id=0;"
    "Object.defineProperty(window,'scpp',{value:Object.freeze({invoke(command,payload){"
    "return new Promise((resolve,reject)=>{const n=++id;const msg=JSON.stringify({id:n,command,payload});"
    "pending.set(n,[resolve,reject]);window.webkit.messageHandlers.scpp.postMessage(msg);});}})});"
    "Object.defineProperty(window,'__scppReply',{value:(id,ok,value)=>{"
    "const item=pending.get(id);if(item){pending.delete(id);item[ok?0:1](value);}}});})();";

static NSString *serialize(id value) {
    if (!value) return nil;
    NSData *data = [NSJSONSerialization dataWithJSONObject:value
        options:NSJSONWritingFragmentsAllowed | NSJSONWritingWithoutEscapingSlashes error:NULL];
    return data ? [[NSString alloc] initWithData:data encoding:NSUTF8StringEncoding] : nil;
}

static BOOL app_url(NSURL *url) {
    return [url.scheme isEqualToString:@"scpp-app"] && [url.host isEqualToString:@"app"] &&
           !url.port && !url.user && !url.password;
}

/* Follow in-root links once, then reopen every canonical component beneath the pinned root. */
static int open_asset(int root, NSString *path) {
    if (root < 0 || ![path hasPrefix:@"/"] || [path rangeOfString:@"\0"].location != NSNotFound) return -1;
    char folder[PATH_MAX], canonical[PATH_MAX];
    if (fcntl(root, F_GETPATH, folder) < 0) return -1;
    NSString *base = [[NSFileManager defaultManager] stringWithFileSystemRepresentation:folder length:strlen(folder)];
    NSString *candidate = [base stringByAppendingPathComponent:path];
    if (!realpath(candidate.fileSystemRepresentation, canonical)) return -1;
    const size_t size = strlen(folder);
    if (strncmp(canonical, folder, size) || (size != 1 && canonical[size] != '/')) return -1;
    char *relative = canonical + size + (size != 1);
    if (!*relative) return -1;
    int directory = openat(root, ".", O_DIRECTORY | O_RDONLY | O_CLOEXEC);
    while (directory >= 0) {
        char *slash = strchr(relative, '/');
        if (slash) *slash = 0;
        int flags = O_RDONLY | O_CLOEXEC | O_NOFOLLOW | (slash ? O_DIRECTORY : O_NONBLOCK);
        int next = openat(directory, relative, flags);
        close(directory);
        if (next < 0) return -1;
        if (!slash) {
            struct stat status;
            if (fstat(next, &status) == 0 && S_ISREG(status.st_mode)) return next;
            close(next);
            return -1;
        }
        directory = next;
        relative = slash + 1;
    }
    return -1;
}

@interface SCPPObservation : NSObject {
    @public
    char *uriBytes, *messageBytes, *commandBytes, *payloadBytes;
}
@property(nonatomic) int64_t order, kind, request;
@property(nonatomic, copy) NSString *uri, *message, *command, *payload;
@end
@implementation SCPPObservation
- (void)dealloc {
    free(uriBytes);
    free(messageBytes);
    free(commandBytes);
    free(payloadBytes);
}
@end

static _Thread_local uint64_t attached_views;

int64_t scpp_webview_host_attached(void) {
    return attached_views != 0;
}

@interface SCPPPage : NSObject <WKNavigationDelegate, WKScriptMessageHandler, WKURLSchemeHandler>
@property(nonatomic, strong) WKWebView *view;
@property(nonatomic) BOOL attached;
@property(nonatomic, strong) NSMutableArray<SCPPObservation *> *events;
@property(nonatomic, strong) NSData *html;
@property(nonatomic) int folder;
@property(nonatomic) BOOL privileged;
@end

@implementation SCPPPage
- (instancetype)init {
    if ((self = [super init])) {
        _folder = -1;
        _events = [NSMutableArray new];
    }
    return self;
}
- (void)dealloc {
    if (_folder >= 0) close(_folder);
}
- (SCPPObservation *)observe:(int64_t)kind message:(NSString *)message {
    SCPPObservation *event = [SCPPObservation new];
    event.order = scpp_ui_host_event_order();
    event.kind = kind;
    event.uri = self.view.URL.absoluteString ?: @"";
    event.message = message ?: @"";
    [self.events addObject:event];
    return event;
}
- (void)webView:(WKWebView *)view didStartProvisionalNavigation:(WKNavigation *)navigation {
    if (view == self.view) [self observe:1 message:nil];
}
- (void)webView:(WKWebView *)view didFinishNavigation:(WKNavigation *)navigation {
    if (view == self.view) [self observe:2 message:nil];
}
- (void)webView:(WKWebView *)view didFailNavigation:(WKNavigation *)navigation withError:(NSError *)error {
    if (view == self.view) [self observe:3 message:error.localizedDescription];
}
- (void)webView:(WKWebView *)view didFailProvisionalNavigation:(WKNavigation *)navigation withError:(NSError *)error {
    if (view == self.view) [self observe:3 message:error.localizedDescription];
}
- (void)webView:(WKWebView *)view decidePolicyForNavigationAction:(WKNavigationAction *)action
        decisionHandler:(void (^)(WKNavigationActionPolicy))decision {
    NSURL *url = action.request.URL;
    BOOL allowed = self.privileged ? app_url(url) :
        ([url.scheme isEqualToString:@"https"] || [url.scheme isEqualToString:@"http"]);
    decision(view == self.view && action.targetFrame && allowed ?
             WKNavigationActionPolicyAllow : WKNavigationActionPolicyCancel);
}
- (void)userContentController:(WKUserContentController *)controller didReceiveScriptMessage:(WKScriptMessage *)message {
    if (!self.privileged || message.webView != self.view || !message.frameInfo.mainFrame ||
        controller != self.view.configuration.userContentController || !app_url(message.frameInfo.request.URL) ||
        ![message.body isKindOfClass:NSString.class]) return;
    NSData *bytes = [message.body dataUsingEncoding:NSUTF8StringEncoding];
    if (!bytes.length) return;
    id input = [NSJSONSerialization JSONObjectWithData:bytes options:0 error:NULL];
    if (![input isKindOfClass:NSDictionary.class]) return;
    NSNumber *number = input[@"id"];
    NSString *command = input[@"command"];
    if (![number isKindOfClass:NSNumber.class] || number.longLongValue <= 0 ||
        strchr("cB", number.objCType[0]) != NULL || number.doubleValue != (double)number.longLongValue ||
        ![command isKindOfClass:NSString.class] || [command rangeOfString:@"\0"].location != NSNotFound) return;
    NSString *payload = serialize(input[@"payload"]);
    if (!payload) return;
    SCPPObservation *event = [self observe:4 message:message.body];
    event.request = number.longLongValue;
    event.command = command;
    event.payload = payload;
}
- (void)webView:(WKWebView *)view startURLSchemeTask:(id<WKURLSchemeTask>)task {
    NSURL *url = task.request.URL;
    NSData *data = nil;
    if (view == self.view && app_url(url)) {
        if ([url.path isEqualToString:@"/index.html"]) data = self.html;
        if (!data) {
            int fd = open_asset(self.folder, url.path);
            if (fd >= 0) {
                NSFileHandle *file = [[NSFileHandle alloc] initWithFileDescriptor:fd closeOnDealloc:YES];
                data = [file readDataToEndOfFileAndReturnError:NULL];
                [file closeAndReturnError:NULL];
            }
        }
    }
    if (!data) {
        [task didFailWithError:[NSError errorWithDomain:NSURLErrorDomain code:NSURLErrorFileDoesNotExist userInfo:nil]];
        return;
    }
    NSDictionary *types = @{@"html":@"text/html", @"htm":@"text/html", @"js":@"text/javascript",
        @"mjs":@"text/javascript", @"css":@"text/css", @"json":@"application/json", @"svg":@"image/svg+xml",
        @"png":@"image/png", @"jpg":@"image/jpeg", @"jpeg":@"image/jpeg", @"gif":@"image/gif", @"webp":@"image/webp",
        @"woff":@"font/woff", @"woff2":@"font/woff2", @"wasm":@"application/wasm"};
    NSString *mime = types[url.pathExtension.lowercaseString] ?: @"application/octet-stream";
    NSHTTPURLResponse *response = [[NSHTTPURLResponse alloc] initWithURL:url statusCode:200 HTTPVersion:@"HTTP/1.1"
        headerFields:@{@"Content-Type":mime, @"Content-Security-Policy":policy, @"X-Content-Type-Options":@"nosniff"}];
    [task didReceiveResponse:response];
    [task didReceiveData:data];
    [task didFinish];
}
- (void)webView:(WKWebView *)view stopURLSchemeTask:(id<WKURLSchemeTask>)task {
    /* Requests complete synchronously on the delegate queue. */
}
@end

static void *stage(BOOL privileged, int folder) {
    scpp_ui_host_require_owner();
    @autoreleasepool {
        SCPPPage *page = [SCPPPage new];
        page.folder = folder;
        page.privileged = privileged;
        WKWebViewConfiguration *config = [WKWebViewConfiguration new];
        config.websiteDataStore = [WKWebsiteDataStore nonPersistentDataStore];
        if (privileged) {
            [config setURLSchemeHandler:page forURLScheme:@"scpp-app"];
            WKUserScript *script = [[WKUserScript alloc] initWithSource:bridge
                injectionTime:WKUserScriptInjectionTimeAtDocumentStart forMainFrameOnly:YES];
            [config.userContentController addUserScript:script];
            [config.userContentController addScriptMessageHandler:page name:@"scpp"];
        }
        page.view = [[WKWebView alloc] initWithFrame:NSZeroRect configuration:config];
        if (!page.view) return NULL;
        page.view.navigationDelegate = page;
        return (__bridge_retained void *)page;
    }
}

void *scpp_webview_host_stage_html(void) { return stage(YES, -1); }
void *scpp_webview_host_stage_website(void) { return stage(NO, -1); }

void *scpp_webview_host_stage_folder(const char *folder) {
    @autoreleasepool {
        int root = open(folder, O_RDONLY | O_DIRECTORY | O_CLOEXEC);
        if (root < 0) return NULL;
        int index = open_asset(root, @"/index.html");
        if (index < 0) { close(root); return NULL; }
        close(index);
        return stage(YES, root);
    }
}

int64_t scpp_webview_host_attach_ui(void *window, void *token) {
    @autoreleasepool {
        NSView *parent = scpp_ui_host_native_window(window).contentView;
        SCPPPage *page = (__bridge SCPPPage *)token;
        if (!parent || parent.subviews.count || !page.view || page.attached) return 0;
        page.view.frame = parent.bounds;
        page.view.autoresizingMask = NSViewWidthSizable | NSViewHeightSizable;
        [parent addSubview:page.view];
        page.attached = YES;
        ++attached_views;
        return 1;
    }
}

void scpp_webview_host_load_uri(void *token, const char *uri) {
    @autoreleasepool {
        SCPPPage *page = (__bridge SCPPPage *)token;
        NSURL *url = [NSURL URLWithString:[NSString stringWithUTF8String:uri]];
        if (url) [page.view loadRequest:[NSURLRequest requestWithURL:url]];
        else [page observe:3 message:@"Invalid URL"];
    }
}

void scpp_webview_host_load_folder(void *token) {
    scpp_webview_host_load_uri(token, startURL.UTF8String);
}

void scpp_webview_host_load_html(void *token, const char *html) {
    @autoreleasepool {
        SCPPPage *page = (__bridge SCPPPage *)token;
        page.html = [NSData dataWithBytes:html length:strlen(html)];
        scpp_webview_host_load_folder(token);
    }
}

void scpp_webview_host_evaluate(void *token, const char *script, int64_t length) {
    @autoreleasepool {
        SCPPPage *page = (__bridge SCPPPage *)token;
        NSString *text = [[NSString alloc] initWithBytes:script length:(NSUInteger)length encoding:NSUTF8StringEncoding];
        if (page.privileged && text) [page.view evaluateJavaScript:text completionHandler:nil];
    }
}

void *scpp_webview_host_event_take(void *token) {
    @autoreleasepool {
        SCPPPage *page = (__bridge SCPPPage *)token;
        SCPPObservation *event = page.events.firstObject;
        if (!event) return NULL;
        /* UTF8String may point into the current autorelease pool. Pin bytes until event_drop. */
        if (!event->uriBytes) event->uriBytes = strdup(event.uri.UTF8String ?: "");
        if (!event->messageBytes) event->messageBytes = strdup(event.message.UTF8String ?: "");
        if (!event->commandBytes) event->commandBytes = strdup(event.command.UTF8String ?: "");
        if (!event->payloadBytes) event->payloadBytes = strdup(event.payload.UTF8String ?: "null");
        if (!event->uriBytes || !event->messageBytes || !event->commandBytes || !event->payloadBytes) return NULL;
        [page.events removeObjectAtIndex:0];
        return (__bridge_retained void *)event;
    }
}

#define OBSERVATION(token) ((__bridge SCPPObservation *)(token))
int64_t scpp_webview_host_event_order(void *event) { return OBSERVATION(event).order; }
int64_t scpp_webview_host_event_kind(void *event) { return OBSERVATION(event).kind; }
int64_t scpp_webview_host_event_request(void *event) { return OBSERVATION(event).request; }
const char *scpp_webview_host_event_uri(void *event) { return OBSERVATION(event)->uriBytes; }
const char *scpp_webview_host_event_message(void *event) { return OBSERVATION(event)->messageBytes; }
const char *scpp_webview_host_event_command(void *event) { return OBSERVATION(event)->commandBytes; }
const char *scpp_webview_host_event_payload(void *event) { return OBSERVATION(event)->payloadBytes; }
void scpp_webview_host_event_drop(void *event) {
    @autoreleasepool { (void)(__bridge_transfer SCPPObservation *)event; }
}

char *scpp_webview_host_normalize_json(const char *text, int64_t length) {
    if (length <= 0 || memchr(text, 0, (size_t)length)) return NULL;
    @autoreleasepool {
        NSData *bytes = [NSData dataWithBytes:text length:(NSUInteger)length];
        id value = [NSJSONSerialization JSONObjectWithData:bytes options:NSJSONReadingFragmentsAllowed error:NULL];
        NSString *normalized = serialize(value);
        return normalized ? strdup(normalized.UTF8String) : NULL;
    }
}

char *scpp_webview_host_error_json(const char *code, const char *message) {
    @autoreleasepool {
        NSString *text = serialize(@{@"code":[NSString stringWithUTF8String:code],
                                     @"message":[NSString stringWithUTF8String:message]});
        return text ? strdup(text.UTF8String) : NULL;
    }
}

void scpp_webview_host_text_drop(char *text) { free(text); }

void scpp_webview_host_reply(void *token, int64_t request, int64_t ok, const char *serialized) {
    @autoreleasepool {
        SCPPPage *page = (__bridge SCPPPage *)token;
        if (!page.privileged) return;
        NSDictionary *args = @{@"request":@(request), @"ok":@(ok != 0),
                               @"serialized":[NSString stringWithUTF8String:serialized]};
        [page.view callAsyncJavaScript:@"window.__scppReply(request,ok,JSON.parse(serialized))"
                             arguments:args inFrame:nil inContentWorld:WKContentWorld.pageWorld completionHandler:nil];
    }
}

void scpp_webview_host_drop(void *token) {
    scpp_ui_host_require_owner();
    @autoreleasepool {
        SCPPPage *page = (__bridge_transfer SCPPPage *)token;
        if (page.attached) --attached_views;
        page.view.navigationDelegate = nil;
        if (page.privileged) [page.view.configuration.userContentController removeScriptMessageHandlerForName:@"scpp"];
        [page.view stopLoading];
        [page.view removeFromSuperview];
        page.view = nil;
    }
}
