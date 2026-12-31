#import <AppKit/AppKit.h>
#import <WebKit/WebKit.h>
#include "embedded_smoke.h"

@interface SmokeHost : NSObject <WKScriptMessageHandler>
@property(nonatomic, strong) NSWindow *window;
@property(nonatomic, strong) WKWebView *view;
@property(nonatomic) NSUInteger observations;
@property(nonatomic) NSUInteger messages;
@end

@implementation SmokeHost
- (void)userContentController:(WKUserContentController *)controller
      didReceiveScriptMessage:(WKScriptMessage *)message
{
    if (![NSThread isMainThread] || message.webView != self.view || !message.frameInfo.mainFrame ||
        controller != self.view.configuration.userContentController ||
        ![message.body isEqual:@"local-apple-smoke"]) abort();
    self.messages++;
}
@end

static int32_t ready(void *context)
{
    SmokeHost *host = (__bridge SmokeHost *)context;
    if (![NSThread isMainThread]) return -1;
    host.observations++;
    return host.view.window == host.window && host.view.superview == host.window.contentView;
}

static void observe(SmokeHost *host)
{
    scpp_embedded_smoke_host_v1 descriptor = {1, (__bridge void *)host, ready};
    uint8_t bytes[256];
    size_t written = 0;
    if (scpp_embedded_smoke_v1(&descriptor, bytes, sizeof bytes, &written) ||
        written > sizeof bytes || fwrite(bytes, 1, written, stdout) != written) abort();
    putchar('\n');
}

int main(void)
{
    @autoreleasepool {
        [NSApplication sharedApplication];
        [NSApp finishLaunching];
        SmokeHost *host = [SmokeHost new];
        host.window = [[NSWindow alloc] initWithContentRect:NSMakeRect(0, 0, 400, 300)
            styleMask:NSWindowStyleMaskTitled backing:NSBackingStoreBuffered defer:NO];
        if (!host.window) return 1;
        host.window.releasedWhenClosed = NO;
        observe(host);
        WKWebViewConfiguration *config = [WKWebViewConfiguration new];
        config.websiteDataStore = [WKWebsiteDataStore nonPersistentDataStore];
        [config.userContentController addScriptMessageHandler:host name:@"smoke"];
        host.view = [[WKWebView alloc] initWithFrame:host.window.contentView.bounds configuration:config];
        [host.window.contentView addSubview:host.view];
        observe(host);
        [host.view loadHTMLString:@"<script>window.webkit.messageHandlers.smoke.postMessage('local-apple-smoke')</script>"
                         baseURL:nil];
        NSDate *deadline = [NSDate dateWithTimeIntervalSinceNow:30];
        while (!host.messages && deadline.timeIntervalSinceNow > 0) {
            [[NSRunLoop mainRunLoop] runUntilDate:[NSDate dateWithTimeIntervalSinceNow:0.05]];
        }
        [config.userContentController removeScriptMessageHandlerForName:@"smoke"];
        [host.view removeFromSuperview];
        observe(host);
        host.view = nil;
        [host.window close];
        if (host.observations != 3 || host.messages != 1) return 2;
    }
    return 0;
}
