<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Sign In | Vanthara</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sign in to your Vantara commerce workspace.">
    <link rel="shortcut icon" href="{{ asset('assets/logo/vantara_favicon.png') }}">
    <link href="assets/css/bootstrap.min.css" id="bootstrap-style" rel="stylesheet" type="text/css" />
    <link href="assets/css/icons.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/app.min.css" id="app-style" rel="stylesheet" type="text/css" />
    @include('layouts.partials.admin-theme')
    <script src="assets/js/plugin.js"></script>
</head>
<body class="admin-auth">
    <main class="auth-shell">
        <aside class="auth-story" aria-label="Vantara commerce workspace">
            <div class="auth-brand">
                <img src="{{ asset('assets/logo/vantara_logo.png') }}" alt="Vantara">
            </div>
            <div class="auth-story-content">
                <div class="eyebrow">Vantara commerce</div>
                <h1>A fresh perspective<br>on your store.</h1>
                <p>Your products, orders, and customers. One thoughtfully organized workspace.</p>
            </div>
            <div class="auth-story-footer">
                <i class="bx bx-store-alt" aria-hidden="true"></i>
                <span>Everything you need to keep business growing.</span>
            </div>
        </aside>

        <section class="auth-form-side" aria-labelledby="login-title">
            <div class="auth-form-wrap">
                <img class="auth-mobile-brand" src="{{ asset('assets/logo/vantara_logo.png') }}" alt="Vantara">
                <div class="auth-kicker"><i class="bx bx-grid-alt" aria-hidden="true"></i> ADMIN WORKSPACE</div>
                <h2 id="login-title">Welcome back.</h2>
                <p class="auth-intro">Sign in to manage your store.</p>

                @if (session()->has('message'))
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <strong>{{ session('title') }} ! &nbsp;</strong>{{ session('message') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <form class="form-horizontal" method="post" action="{{ route('login.validate') }}">
                    @csrf
                    <div class="mb-4">
                        <label for="username" class="form-label">Username</label>
                        <input type="text" class="form-control" id="username" name="username"
                            placeholder="Enter your username" autocomplete="username" required>
                        @error('username')
                            <span class="text-danger">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group auth-pass-inputgroup">
                            <input type="password" id="password" name="password" class="form-control"
                                placeholder="Enter your password" autocomplete="current-password"
                                aria-label="Password" aria-describedby="password-addon" required>
                            <button class="btn btn-light" type="button" id="password-addon" aria-label="Show or hide password">
                                <i class="mdi mdi-eye-outline" aria-hidden="true"></i>
                            </button>
                        </div>
                        @error('password')
                            <span class="text-danger">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="remember-check" id="remember-check">
                        <label class="form-check-label" for="remember-check">Remember me</label>
                    </div>

                    <div class="mt-4 d-grid">
                        <button class="btn btn-primary auth-submit waves-effect waves-light" type="submit">
                            Sign in <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
                        </button>
                    </div>
                </form>

                <p class="auth-copyright">&copy; <script>document.write(new Date().getFullYear())</script> Vanthara. All rights reserved.</p>
            </div>
        </section>
    </main>
    <script src="assets/libs/jquery/jquery.min.js"></script>
    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/libs/metismenu/metisMenu.min.js"></script>
    <script src="assets/libs/simplebar/simplebar.min.js"></script>
    <script src="assets/libs/node-waves/waves.min.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
