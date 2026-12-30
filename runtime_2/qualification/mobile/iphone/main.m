#import <UIKit/UIKit.h>
#import <WebKit/WebKit.h>

#include "embedded_smoke.h"

@interface ScppMobileSmokeAppDelegate : UIResponder <UIApplicationDelegate>
@end

@implementation ScppMobileSmokeAppDelegate
@end

@interface ScppMobileSmokeSceneDelegate : UIResponder <UIWindowSceneDelegate>
@property (nonatomic, strong) UIWindow *window;
@property (nonatomic, strong) WKWebView *webView;
@property (nonatomic) NSUInteger observationCalls;
- (int32_t)webViewReady;
@end

static int32_t webViewHostReady(void *context)
{
    ScppMobileSmokeSceneDelegate *delegate = (__bridge ScppMobileSmokeSceneDelegate *)context;
    delegate.observationCalls++;
    return [delegate webViewReady];
}

@implementation ScppMobileSmokeSceneDelegate

- (int32_t)webViewReady
{
    return self.webView != nil && self.webView.window == self.window && self.window != nil ? 1 : 0;
}

- (NSString *)observePhase:(NSString *)phase
                      host:(const scpp_embedded_smoke_host_v1 *)host
                 directory:(NSURL *)directory
              observations:(NSMutableArray *)observations
{
    uint8_t bytes[4096];
    size_t written = 0;
    int32_t ready = [self webViewReady];
    self.observationCalls = 0;
    int32_t status = scpp_embedded_smoke_v1(host, bytes, sizeof(bytes), &written);
    NSString *artifact = [phase stringByAppendingPathExtension:@"json"];
    [observations addObject:@{
        @"phase": phase,
        @"host_ready": @(ready),
        @"status": @(status),
        @"artifact": artifact,
    }];
    if (self.observationCalls != 1) {
        return [NSString stringWithFormat:@"%@ observed the native host %lu times", phase,
                                          (unsigned long)self.observationCalls];
    }
    if (status != 0 || written == 0 || written > sizeof(bytes)) {
        return [NSString stringWithFormat:@"%@ returned status %d and %zu bytes", phase, status, written];
    }

    NSData *data = [NSData dataWithBytes:bytes length:written];
    NSError *error = nil;
    if (![data writeToURL:[directory URLByAppendingPathComponent:artifact]
                  options:NSDataWritingAtomic error:&error]) {
        return [NSString stringWithFormat:@"%@ could not save the authored bytes: %@", phase, error];
    }
    return nil;
}

- (void)runSmoke
{
    NSFileManager *files = [NSFileManager defaultManager];
    NSURL *directory = [files URLsForDirectory:NSDocumentDirectory inDomains:NSUserDomainMask].firstObject;
    NSError *error = nil;
    if (directory == nil || ![files createDirectoryAtURL:directory withIntermediateDirectories:YES
                                                attributes:nil error:&error]) {
        NSLog(@"Cannot open the result directory: %@", error);
        return;
    }

    const scpp_embedded_smoke_host_v1 host = {
        .version = 1,
        .context = (__bridge void *)self,
        .webview_host_ready = webViewHostReady,
    };
    NSMutableArray *observations = [NSMutableArray arrayWithCapacity:3];
    NSString *failure = [self observePhase:@"initial" host:&host directory:directory observations:observations];
    if (failure == nil) {
        UIView *parent = self.window.rootViewController.view;
        self.webView = [[WKWebView alloc] initWithFrame:parent.bounds];
        self.webView.autoresizingMask = UIViewAutoresizingFlexibleWidth | UIViewAutoresizingFlexibleHeight;
        [parent addSubview:self.webView];

        failure = [self observePhase:@"attached" host:&host directory:directory observations:observations];
        [self.webView removeFromSuperview];
    }
    if (failure == nil) {
        failure = [self observePhase:@"detached" host:&host directory:directory observations:observations];
    }
    self.webView = nil;

    NSDictionary *receipt = @{
        @"observed_ios": UIDevice.currentDevice.systemVersion,
        @"observations": observations,
        @"failure": failure ?: (id)[NSNull null],
    };
    NSData *data = [NSJSONSerialization dataWithJSONObject:receipt options:0 error:&error];
    if (data == nil || ![data writeToURL:[directory URLByAppendingPathComponent:@"report.json"]
                              options:NSDataWritingAtomic error:&error]) {
        NSLog(@"Cannot save the host receipt: %@", error);
    }
}

- (void)scene:(UIScene *)scene willConnectToSession:(UISceneSession *)session
      options:(UISceneConnectionOptions *)connectionOptions
{
    (void)session;
    (void)connectionOptions;
    if (![scene isKindOfClass:[UIWindowScene class]]) {
        NSLog(@"Expected a window scene");
        return;
    }
    self.window = [[UIWindow alloc] initWithWindowScene:(UIWindowScene *)scene];
    self.window.rootViewController = [[UIViewController alloc] init];
    self.window.rootViewController.view.backgroundColor = [UIColor whiteColor];
    [self.window makeKeyAndVisible];
    dispatch_async(dispatch_get_main_queue(), ^{
        [self runSmoke];
    });
}

@end

int main(int argc, char **argv)
{
    @autoreleasepool {
        return UIApplicationMain(argc, argv, nil, NSStringFromClass([ScppMobileSmokeAppDelegate class]));
    }
}
