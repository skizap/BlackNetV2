<?php $this->layout('main'); ?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-4">
        <div class="card shadow">
            <div class="card-header bg-primary text-white text-center">
                <h4><i class="fas fa-sign-in-alt"></i> Login</h4>
                <p class="mb-0">Sign in to your BlackNet v2 account</p>
            </div>
            <div class="card-body">
                <form method="POST" action="/login" id="loginForm">
                    <?php echo csrf_field(); ?>

                    <div class="mb-3">
                        <label for="username" class="form-label">
                            <i class="fas fa-user"></i> Username or Email
                        </label>
                        <input type="text"
                               class="form-control <?php echo isset($errors['username']) ? 'is-invalid' : ''; ?>"
                               id="username"
                               name="username"
                               value="<?php echo htmlspecialchars($old['username'] ?? ''); ?>"
                               required
                               autofocus>
                        <?php if (isset($errors['username'])): ?>
                        <div class="invalid-feedback">
                            <?php echo htmlspecialchars($errors['username']); ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">
                            <i class="fas fa-lock"></i> Password
                        </label>
                        <div class="input-group">
                            <input type="password"
                                   class="form-control <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>"
                                   id="password"
                                   name="password"
                                   required>
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <?php if (isset($errors['password'])): ?>
                        <div class="invalid-feedback">
                            <?php echo htmlspecialchars($errors['password']); ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="remember" name="remember">
                        <label class="form-check-label" for="remember">
                            Remember me
                        </label>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg" id="loginBtn">
                            <i class="fas fa-sign-in-alt"></i> Sign In
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer text-center">
                <p class="mb-2">Don't have an account?
                    <a href="/register" class="text-decoration-none">Register here</a>
                </p>
                <p class="mb-0">
                    <a href="/forgot-password" class="text-decoration-none">Forgot your password?</a>
                </p>
            </div>
        </div>

        <!-- Security Information -->
        <div class="alert alert-info mt-3">
            <h6><i class="fas fa-shield-alt"></i> Security Features</h6>
            <ul class="mb-0 small">
                <li>Multi-factor authentication support</li>
                <li>Brute force protection</li>
                <li>Secure password hashing</li>
                <li>Session management</li>
                <li>CSRF protection</li>
            </ul>
        </div>
    </div>
</div>

<script>
document.getElementById('togglePassword').addEventListener('click', function() {
    const password = document.getElementById('password');
    const icon = this.querySelector('i');

    if (password.type === 'password') {
        password.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        password.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
});

// Form validation
document.getElementById('loginForm').addEventListener('submit', function(e) {
    const username = document.getElementById('username').value.trim();
    const password = document.getElementById('password').value;

    if (!username || !password) {
        e.preventDefault();
        alert('Please fill in all required fields');
        return false;
    }

    // Show loading state
    const btn = document.getElementById('loginBtn');
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Signing in...';
    btn.disabled = true;
});
</script>