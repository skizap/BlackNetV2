<?php $this->layout('main'); ?>

<!-- Hero Section -->
<div class="hero-section bg-primary text-white py-5">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <h1 class="display-4 fw-bold">
                    <i class="fas fa-shield-alt"></i>
                    BlackNet v2
                </h1>
                <p class="lead">
                    Advanced Educational Cybersecurity Platform
                </p>
                <p class="mb-4">
                    Learn cybersecurity through hands-on experience with our comprehensive
                    educational botnet simulation platform. Master security concepts safely.
                </p>
                <?php if (!authenticated()): ?>
                <div class="d-flex gap-2">
                    <a href="/register" class="btn btn-light btn-lg">
                        <i class="fas fa-user-plus"></i> Get Started
                    </a>
                    <a href="/login" class="btn btn-outline-light btn-lg">
                        <i class="fas fa-sign-in-alt"></i> Login
                    </a>
                </div>
                <?php else: ?>
                <a href="/dashboard" class="btn btn-light btn-lg">
                    <i class="fas fa-tachometer-alt"></i> Go to Dashboard
                </a>
                <?php endif; ?>
            </div>
            <div class="col-lg-6">
                <div class="text-center">
                    <i class="fas fa-network-wired display-1 text-light opacity-25"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Features Section -->
<div class="py-5">
    <div class="container">
        <div class="row text-center mb-5">
            <div class="col">
                <h2 class="display-5 fw-bold">Platform Features</h2>
                <p class="lead text-muted">Comprehensive cybersecurity education tools</p>
            </div>
        </div>

        <div class="row g-4">
            <?php foreach ($features as $feature): ?>
            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm hover-card">
                    <div class="card-body text-center p-4">
                        <div class="feature-icon mb-3">
                            <i class="fas <?php echo htmlspecialchars($feature['icon']); ?> fa-3x text-primary"></i>
                        </div>
                        <h5 class="card-title fw-bold"><?php echo htmlspecialchars($feature['title']); ?></h5>
                        <p class="card-text text-muted"><?php echo htmlspecialchars($feature['description']); ?></p>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Statistics Section -->
<?php if (!empty($stats)): ?>
<div class="bg-light py-5">
    <div class="container">
        <div class="row text-center mb-5">
            <div class="col">
                <h2 class="display-5 fw-bold">Platform Statistics</h2>
                <p class="lead text-muted">Real-time system metrics</p>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-3">
                <div class="card text-center border-0 shadow-sm">
                    <div class="card-body">
                        <div class="h1 text-primary mb-2">
                            <i class="fas fa-users"></i>
                        </div>
                        <h3 class="card-title"><?php echo number_format($stats['total_users']); ?></h3>
                        <p class="card-text text-muted">Total Users</p>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card text-center border-0 shadow-sm">
                    <div class="card-body">
                        <div class="h1 text-success mb-2">
                            <i class="fas fa-desktop"></i>
                        </div>
                        <h3 class="card-title"><?php echo number_format($stats['active_clients']); ?></h3>
                        <p class="card-text text-muted">Active Clients</p>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card text-center border-0 shadow-sm">
                    <div class="card-body">
                        <div class="h1 text-warning mb-2">
                            <i class="fas fa-clock"></i>
                        </div>
                        <h3 class="card-title"><?php echo number_format($stats['pending_commands']); ?></h3>
                        <p class="card-text text-muted">Pending Commands</p>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card text-center border-0 shadow-sm">
                    <div class="card-body">
                        <div class="h1 text-danger mb-2">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <h3 class="card-title"><?php echo number_format($stats['failed_commands_24h']); ?></h3>
                        <p class="card-text text-muted">Failed (24h)</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Educational Topics Section -->
<div class="py-5">
    <div class="container">
        <div class="row text-center mb-5">
            <div class="col">
                <h2 class="display-5 fw-bold">Educational Resources</h2>
                <p class="lead text-muted">Master cybersecurity through structured learning</p>
            </div>
        </div>

        <div class="row g-4">
            <?php foreach ($topics as $topic): ?>
            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm hover-card">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <h5 class="card-title fw-bold mb-0"><?php echo htmlspecialchars($topic['title']); ?></h5>
                            <span class="badge bg-primary"><?php echo htmlspecialchars($topic['level']); ?></span>
                        </div>
                        <p class="card-text text-muted"><?php echo htmlspecialchars($topic['description']); ?></p>
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="text-muted">
                                <i class="fas fa-clock"></i>
                                <?php echo htmlspecialchars($topic['duration']); ?>
                            </small>
                            <a href="/education/<?php echo htmlspecialchars($topic['slug']); ?>"
                               class="btn btn-primary btn-sm">
                                <i class="fas fa-book"></i> Learn More
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Call to Action -->
<div class="bg-primary text-white py-5">
    <div class="container text-center">
        <h2 class="display-5 fw-bold mb-3">Ready to Start Learning?</h2>
        <p class="lead mb-4">
            Join thousands of cybersecurity students who are mastering security concepts safely.
        </p>
        <?php if (!authenticated()): ?>
        <div class="d-flex justify-content-center gap-3">
            <a href="/register" class="btn btn-light btn-lg">
                <i class="fas fa-rocket"></i> Start Your Journey
            </a>
            <a href="/education" class="btn btn-outline-light btn-lg">
                <i class="fas fa-info-circle"></i> Learn More
            </a>
        </div>
        <?php else: ?>
        <a href="/dashboard" class="btn btn-light btn-lg">
            <i class="fas fa-tachometer-alt"></i> Access Your Dashboard
        </a>
        <?php endif; ?>
    </div>
</div>

<style>
.hero-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 60vh;
    display: flex;
    align-items: center;
}

.hover-card {
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.hover-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.1) !important;
}

.feature-icon {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(45deg, #007bff, #28a745);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    color: white;
}
</style>