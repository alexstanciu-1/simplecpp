/* AppKit transports window state and one nonblocking iteration of the main run loop. */
#import <AppKit/AppKit.h>
#include <pthread.h>
#include <stdint.h>
#include <stdlib.h>
#include <string.h>

static BOOL initialized;
static int64_t event_order;

int64_t scpp_ui_host_owner(void) {
    return pthread_main_np() && initialized;
}

void scpp_ui_host_require_owner(void) {
    if (!scpp_ui_host_owner()) abort();
}

int64_t scpp_ui_host_initialize(void) {
    if (!pthread_main_np()) return 0;
    @autoreleasepool {
        if (!initialized) {
            NSApplication *app = [NSApplication sharedApplication];
            if (!app) return 0;
            [app finishLaunching];
            initialized = YES;
        }
        return 1;
    }
}

int64_t scpp_ui_host_event_order(void) {
    scpp_ui_host_require_owner();
    if (event_order == INT64_MAX) abort();
    return ++event_order;
}

@interface SCPPWindow : NSObject <NSWindowDelegate>
@property(nonatomic, strong) NSWindow *window;
@property(nonatomic) int64_t closedAt;
@end

@implementation SCPPWindow
- (void)windowWillClose:(NSNotification *)notification {
    (void)notification;
    if (!_closedAt) _closedAt = scpp_ui_host_event_order();
}
@end

int64_t scpp_ui_host_title_valid(const char *text, int64_t length) {
    if (length < 0 || memchr(text, 0, (size_t)length)) return 0;
    @autoreleasepool {
        return [[NSString alloc] initWithBytes:text length:(NSUInteger)length encoding:NSUTF8StringEncoding] != nil;
    }
}

void *scpp_ui_host_window(const char *title, int64_t width, int64_t height) {
    scpp_ui_host_require_owner();
    @autoreleasepool {
        SCPPWindow *state = [SCPPWindow new];
        NSWindowStyleMask mask = NSWindowStyleMaskTitled | NSWindowStyleMaskClosable |
                                 NSWindowStyleMaskResizable | NSWindowStyleMaskMiniaturizable;
        state.window = [[NSWindow alloc] initWithContentRect:NSMakeRect(0, 0, width, height)
                                                  styleMask:mask backing:NSBackingStoreBuffered defer:NO];
        if (!state.window) return NULL;
        state.window.releasedWhenClosed = NO;
        state.window.delegate = state;
        state.window.title = [NSString stringWithUTF8String:title];
        [state.window center];
        return (__bridge_retained void *)state;
    }
}

NSWindow *scpp_ui_host_native_window(void *token) {
    scpp_ui_host_require_owner();
    SCPPWindow *state = (__bridge SCPPWindow *)token;
    return state.closedAt ? nil : state.window;
}

void scpp_ui_host_show(void *token) {
    @autoreleasepool {
        [scpp_ui_host_native_window(token) makeKeyAndOrderFront:nil];
    }
}

void scpp_ui_host_close(void *token) {
    @autoreleasepool {
        [scpp_ui_host_native_window(token) close];
    }
}

int64_t scpp_ui_host_closed_at(void *token) {
    scpp_ui_host_require_owner();
    return ((__bridge SCPPWindow *)token).closedAt;
}

void scpp_ui_host_drop(void *token) {
    scpp_ui_host_require_owner();
    @autoreleasepool {
        SCPPWindow *state = (__bridge_transfer SCPPWindow *)token;
        state.window.delegate = nil;
        if (!state.closedAt) [state.window close];
    }
}

void scpp_ui_host_poll(void) {
    scpp_ui_host_require_owner();
    @autoreleasepool {
        NSEvent *event = [NSApp nextEventMatchingMask:NSEventMaskAny untilDate:[NSDate distantPast]
                                              inMode:NSDefaultRunLoopMode dequeue:YES];
        if (event) [NSApp sendEvent:event];
        [NSApp updateWindows];
        [[NSRunLoop mainRunLoop] runMode:NSDefaultRunLoopMode beforeDate:[NSDate date]];
    }
}
