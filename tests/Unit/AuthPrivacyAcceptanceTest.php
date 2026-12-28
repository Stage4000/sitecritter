<?php
declare(strict_types=1);

use App\Services\RegistrationConflict;
use function Tests\Support\auth_privacy_response;
use function Tests\Support\with_auth_privacy;

require_once dirname(__DIR__) . '/Support/AuthPrivacyFixture.php';

function auth_private_input(array $changes = []): array
{
    return array_replace(['_csrf' => 'synthetic-auth-csrf', 'company_name' => 'Synthetic business',
        'full_name' => 'Synthetic owner', 'email' => 'owner@example.invalid',
        'password' => 'SYNTHETIC-AUTH-PRIVATE-PASSWORD', 'password_confirmation' => 'SYNTHETIC-AUTH-PRIVATE-PASSWORD',
        'api_token' => 'SYNTHETIC-AUTH-PRIVATE-PASSWORD', 'unknown' => ['password' => 'SYNTHETIC-AUTH-PRIVATE-PASSWORD']], $changes);
}

function auth_assert_private_session(): void
{
    test_assert_same(false, str_contains(serialize($_SESSION), 'SYNTHETIC-AUTH-PRIVATE-PASSWORD'));
    test_assert_same(42, $_SESSION['unrelated_cart']);
    test_assert_same('synthetic-auth-csrf', $_SESSION['_csrf_token']);
}

return [
    'Public signup refuses markup, explicit web links, invisible and multiline names before account creation' => static function(): void {
        foreach (['company_name', 'full_name'] as $field) {
            foreach (['<a href="example.invalid">Studio</a>', '<img alt="studio">', 'Look HTTPS://example.invalid',
                "A\nB", "A\0B", "\xff", "\u{a0}\u{200b}"] as $bad) {
                with_auth_privacy(static function($app) use ($field, $bad): void {
                    $input = auth_private_input([$field => $bad]);
                    $response = auth_privacy_response($app, '/register', $input);
                    test_assert_same('/register', $response['headers']['Location']);
                    test_assert_same(0, $app->identity->registrations);
                    test_assert_true(str_contains(serialize(consume_flashes()), 'Use plain text'));
                    auth_assert_private_session();
                });
            }
        }
    },
    'Registration name errors count toward the existing lockout without locking other emails' => static function(): void {
        with_auth_privacy(static function($app): void {
            $invalid = auth_private_input(['company_name' => '<b>Studio</b>']);
            auth_privacy_response($app, '/register', $invalid);
            consume_flashes();
            $same = auth_privacy_response($app, '/register', auth_private_input(['email' => ' OWNER@EXAMPLE.INVALID ']));
            test_assert_same('/register', $same['headers']['Location']);
            test_assert_same(0, $app->identity->registrations);
            test_assert_true(str_contains(serialize(consume_flashes()), 'Too many registration'));
            $other = auth_privacy_response($app, '/register', auth_private_input(['email' => 'neighbor@example.invalid']));
            test_assert_same('/catalog', $other['headers']['Location']);
            test_assert_same(1, $app->identity->registrations);
            auth_assert_private_session();
        }, 1);
    },
    'Signup retains ordinary punctuation, international names, initials and domain businesses' => static function(): void {
        foreach (['Studio <North>', 'Love <3 & Co.', 'atelier.example', 'A. O’Neil-Smith', 'زهرا نیک‌پی', '李', str_repeat('界', 255)] as $name) {
            with_auth_privacy(static function($app) use ($name): void {
                $input = auth_private_input(['company_name' => $name, 'full_name' => $name]);
                test_assert_same('/catalog', auth_privacy_response($app, '/register', $input)['headers']['Location']);
                test_assert_same(1, $app->identity->registrations);
                test_assert_same(false, isset($_SESSION['_old_input']));
                auth_assert_private_session();
            });
        }
    },
    'Login failure and lockout retain only escaped email and never credentials' => static function(): void {
        with_auth_privacy(static function($app, $root): void {
            foreach ([1, 2] as $attempt) {
                $response = auth_privacy_response($app, '/login', auth_private_input(['email' => '"<script>bad</script>@example.invalid']));
                test_assert_same('/login', $response['headers']['Location']);
                test_assert_same(['email' => '"<script>bad</script>@example.invalid'], $_SESSION['_old_input']);
                auth_assert_private_session();
                $view = auth_privacy_response($app, '/login', [], 'GET');
                test_assert_same(false, str_contains($view['body'], '<script>bad</script>'));
                test_assert_same(true, str_contains($view['body'], '&lt;script&gt;bad&lt;/script&gt;'));
                test_assert_same(false, str_contains($view['body'], 'SYNTHETIC-AUTH-PRIVATE-PASSWORD'));
            }
            test_assert_same(1, $app->identity->attempts);
            test_assert_same(true, $app->identity->receivedPassword);
            foreach (glob($root . '/rate-limits/*') ?: [] as $file) {
                test_assert_same(false, str_contains(file_get_contents($file), 'SYNTHETIC-AUTH-PRIVATE-PASSWORD'));
            }
        }, 1);
    },
    'Support sign-in preserves only allowed fixed destinations across a rejected login' => static function (): void {
        with_auth_privacy(static function($app): void {
            foreach (['app','admin'] as $surface) {
                $view=auth_privacy_response($app,'/login',['support_return'=>$surface],'GET');
                test_assert_true(str_contains($view['body'],'return to your Support inbox'));
                test_assert_true(str_contains($view['body'],'name="support_return" value="'.$surface.'"'));
            }
            foreach (['other-surface',['app'],'APP',''] as $invalid) {
                $view=auth_privacy_response($app,'/login',['support_return'=>$invalid],'GET');
                test_assert_true(!str_contains($view['body'],'name="support_return"'));
            }
            $reply=auth_privacy_response($app,'/login',auth_private_input(['support_return'=>'admin','_csrf'=>'wrong']));
            test_assert_same('/login?support_return=admin',$reply['headers']['Location']);
            test_assert_same(0,$app->identity->attempts);
            $reply=auth_privacy_response($app,'/login',auth_private_input(['support_return'=>'app']));
            test_assert_same('/login?support_return=app',$reply['headers']['Location']);
            test_assert_same(['email'=>'owner@example.invalid'],$_SESSION['_old_input']);
            auth_assert_private_session();
            $view=auth_privacy_response($app,'/login',['support_return'=>'app','plan'=>'42'],'GET');
            test_assert_true(str_contains($view['body'],'name="plan" value="42"'));
            test_assert_true(!str_contains($view['body'],'name="support_return"'));
        });
    },
    'Support sign-in navigates only back to a role-appropriate inbox without changing the auth cookie policy' => static function (): void {
        foreach ([
            ['admin','app','/support/'], ['customer','app','/support/'], ['admin','admin','/admin/support'],
            ['customer','admin','/dashboard'], ['customer',['app'],'/dashboard'], ['admin','other-surface','/admin'],
        ] as [$role,$surface,$path]) {
            with_auth_privacy(static function($app) use ($role,$surface,$path): void {
                $app->identity->success=true;
                $app->identity->admin=$role==='admin';
                $app->identity->customer=$role==='customer';
                $reply=auth_privacy_response($app,'/login',auth_private_input(['support_return'=>$surface]));
                test_assert_same($path,$reply['headers']['Location']);
                test_assert_same(\App\SupportDesk\DeviceSessions::CLEAR_COOKIE,$reply['headers']['Set-Cookie']);
                test_assert_same(7,$_SESSION['auth_user_id']);
                auth_assert_private_session();
                $app->identity->currentUser=['id'=>7,'roles'=>[$role],'customer_id'=>$role==='customer'?3:null];
                $reply=auth_privacy_response($app,'/login',['support_return'=>$surface],'GET');
                test_assert_same($path,$reply['headers']['Location']);
                test_assert_same(1,$app->identity->attempts);
            });
        }
    },
    'Support sign-in does not treat a malformed scalar as an admin role' => static function (): void {
        with_auth_privacy(static function($app): void {
            $app->identity->currentUser=['id'=>7,'roles'=>'admin'];
            $controller = new \App\Controllers\AuthController($app);
            $request = new \App\Http\Request('GET','/login',['support_return'=>'admin'],[],'',[]);
            test_assert_same(null,(new ReflectionMethod($controller, 'signedInDestination'))->invoke($controller,$request,true));
        });
    },
    'Registration validation duplicate backend errors and lockout preserve identity without secret error text' => static function(): void {
        foreach (['validation', 'conflict', 'runtime', 'error'] as $failure) {
            with_auth_privacy(static function($app) use ($failure): void {
                if ($failure === 'conflict') { $app->identity->failure = new RegistrationConflict(); }
                if ($failure === 'runtime') { $app->identity->failure = new RuntimeException('SYNTHETIC-AUTH-PRIVATE-PASSWORD backend detail'); }
                if ($failure === 'error') { $app->identity->failure = new ValueError('SYNTHETIC-AUTH-PRIVATE-PASSWORD invalid backend value'); }
                $input = auth_private_input($failure === 'validation' ? ['password' => 'short'] : []);
                $response = auth_privacy_response($app, '/register', $input);
                test_assert_same('/register', $response['headers']['Location']);
                test_assert_same(['company_name' => 'Synthetic business', 'full_name' => 'Synthetic owner', 'email' => 'owner@example.invalid'], $_SESSION['_old_input']);
                auth_assert_private_session();
                $view = auth_privacy_response($app, '/register', [], 'GET');
                test_assert_same(false, str_contains($view['body'], 'SYNTHETIC-AUTH-PRIVATE-PASSWORD'));
                if ($failure === 'conflict') { test_assert_same(true, str_contains($view['body'], 'An account with that email already exists.')); }
                if (in_array($failure, ['runtime', 'error'], true)) { test_assert_same(true, str_contains($view['body'], 'Account creation could not be confirmed.')); }
                auth_privacy_response($app, '/register', $input);
                test_assert_same($failure === 'validation' ? 0 : 1, $app->identity->registrations);
                auth_assert_private_session();
            }, 1);
        }
    },
    'Legacy old input is scrubbed on GET CSRF rejection and direct old-field access' => static function(): void {
        with_auth_privacy(static function($app): void {
            foreach (['/login', '/register'] as $path) {
                $_SESSION['_old_input'] = auth_private_input();
                auth_privacy_response($app, $path, [], 'GET');
                auth_assert_private_session();
                test_assert_same('', old('password'));
                $_SESSION['_old_input'] = auth_private_input();
                auth_privacy_response($app, $path, auth_private_input(['_csrf' => ['malformed']]));
                auth_assert_private_session();
            }
            test_assert_same(0, $app->identity->attempts);
            test_assert_same(0, $app->identity->registrations);
            $_SESSION['_old_input'] = ['password' => 'SYNTHETIC-AUTH-PRIVATE-PASSWORD'];
            test_assert_same('fallback', old('password', 'fallback'));
            test_assert_same(false, isset($_SESSION['_old_input']));
        });
    },
    'Auth old input bounds reject nested oversized invalid UTF8 and binary values without truncation' => static function(): void {
        with_auth_privacy(static function($app): void {
            remember_input(['company_name' => str_repeat('x', 1025), 'full_name' => ['nested'], 'email' => str_repeat('x', 255), 'password' => 'SYNTHETIC-AUTH-PRIVATE-PASSWORD']);
            test_assert_same(false, isset($_SESSION['_old_input']));
            remember_input(['company_name' => "bad\0data", 'full_name' => "\xff", 'email' => new stdClass()]);
            test_assert_same(false, isset($_SESSION['_old_input']));
            remember_input(['company_name' => str_repeat('x', 1024), 'full_name' => str_repeat('y', 1024), 'email' => str_repeat('z', 254)]);
            test_assert_same(2302, array_sum(array_map('strlen', $_SESSION['_old_input'])));
            $_SESSION['_old_input'] = 'SYNTHETIC-AUTH-PRIVATE-PASSWORD';
            sanitize_old_input();
            test_assert_same(false, isset($_SESSION['_old_input']));
            auth_assert_private_session();
        });
    },
    'Malformed auth fields do not cast arrays or objects into persisted form values' => static function(): void {
        with_auth_privacy(static function($app): void {
            set_error_handler(static function(int $severity, string $message): never { throw new ErrorException($message, 0, $severity); });
            try {
                auth_privacy_response($app, '/register', auth_private_input(['company_name' => ['x'], 'full_name' => new stdClass(), 'email' => ['x'], 'password' => ['x']]));
                test_assert_same(0, $app->identity->registrations);
                test_assert_same(false, isset($_SESSION['_old_input']));
                auth_privacy_response($app, '/login', auth_private_input(['email' => ['x'], 'password' => new stdClass()]));
                test_assert_same(false, isset($_SESSION['_old_input']));
                auth_assert_private_session();
            } finally { restore_error_handler(); }
        });
    },
    'Corrected login registration admin redirect and logout clear retained identity' => static function(): void {
        with_auth_privacy(static function($app): void {
            auth_privacy_response($app, '/login', auth_private_input());
            $app->identity->success = true;
            $response = auth_privacy_response($app, '/login', auth_private_input());
            test_assert_same('/dashboard', $response['headers']['Location']);
            test_assert_same(false, isset($_SESSION['_old_input']));
            $app->identity->admin = true;
            $response = auth_privacy_response($app, '/login', auth_private_input());
            test_assert_same('/admin', $response['headers']['Location']);
            test_assert_same(App\SupportDesk\DeviceSessions::CLEAR_COOKIE,$response['headers']['Set-Cookie']);
            $response = auth_privacy_response($app, '/register', auth_private_input());
            test_assert_same('/catalog', $response['headers']['Location']);
            test_assert_same(App\SupportDesk\DeviceSessions::CLEAR_COOKIE,$response['headers']['Set-Cookie']);
            test_assert_same(false, isset($_SESSION['_old_input']));
            remember_input(['email' => 'other-tab@example.invalid']);
            $logout=auth_privacy_response($app, '/logout', ['_csrf' => 'synthetic-auth-csrf']);
            test_assert_same(App\SupportDesk\DeviceSessions::CLEAR_COOKIE,$logout['headers']['Set-Cookie']);
            test_assert_same(false, isset($_SESSION['_old_input']));
            test_assert_same(false, isset($_SESSION['auth_user_id']));
            auth_assert_private_session();
        });
    },
    'Login backend failure is redacted and permits a corrected retry without lockout' => static function(): void {
        with_auth_privacy(static function($app): void {
            $app->identity->failure = new RuntimeException('SYNTHETIC-AUTH-PRIVATE-PASSWORD backend failure');
            auth_privacy_response($app, '/login', auth_private_input());
            auth_assert_private_session();
            test_assert_same(false, isset($_SESSION['auth_user_id']));
            $view = auth_privacy_response($app, '/login', [], 'GET');
            test_assert_same(true, str_contains($view['body'], 'Sign in could not be completed.'));
            $app->identity->failure = null; $app->identity->success = true;
            test_assert_same('/dashboard', auth_privacy_response($app, '/login', auth_private_input())['headers']['Location']);
            test_assert_same(false, isset($_SESSION['_old_input']));
        }, 1);
    },
    'Empty missing or malformed CSRF values cannot invoke authentication even on a new session' => static function(): void {
        with_auth_privacy(static function($app): void {
            unset($_SESSION['_csrf_token']);
            test_assert_same(false, verify_csrf(''));
            $_SESSION['_csrf_token'] = '';
            test_assert_same(false, verify_csrf(''));
            $_SESSION['_csrf_token'] = ['bad'];
            test_assert_same(false, verify_csrf('bad'));
            foreach (['/login', '/register', '/logout'] as $path) {
                auth_privacy_response($app, $path, auth_private_input(['_csrf' => '']));
            }
            test_assert_same(0, $app->identity->attempts);
            test_assert_same(0, $app->identity->registrations);
            test_assert_same(0, $app->identity->logouts);
        });
    },
    'Rejected logout preserves authentication and reports failure instead of success' => static function(): void {
        with_auth_privacy(static function($app): void {
            $_SESSION['auth_user_id'] = 7;
            auth_privacy_response($app, '/logout', ['_csrf' => 'wrong']);
            test_assert_same(7, $_SESSION['auth_user_id']);
            test_assert_same(0, $app->identity->logouts);
            $messages = serialize($_SESSION);
            test_assert_same(false, str_contains($messages, 'You have been signed out.'));
            test_assert_true(str_contains($messages, 'Sign out could not be completed.'));
        });
    },
    'Real web bootstrap scrubs legacy payloads and leaves absent CLI sessions absent' => static function(): void {
        with_auth_privacy(static function(): void {
            $_SESSION['_old_input'] = auth_private_input();
            $status = session_status();
            $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
            test_assert_true($app instanceof App\Application);
            test_assert_same($status, session_status());
            auth_assert_private_session();
            $session = $_SESSION;
            unset($_SESSION);
            try {
                require dirname(__DIR__, 2) . '/bootstrap/app.php';
                test_assert_same(false, isset($_SESSION));
                test_assert_same($status, session_status());
            } finally { $_SESSION = $session; }
        });
    },
];
