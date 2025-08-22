/**
 * BlackNet v2 - Main JavaScript Application
 *
 * Client-side functionality with security considerations
 */

(function() {
    'use strict';

    // Global application object
    window.BlackNet = window.BlackNet || {};

    // CSRF token management
    BlackNet.csrf = {
        getToken: function() {
            return window.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        },

        setupAjax: function() {
            // Add CSRF token to all AJAX requests
            $.ajaxSetup({
                headers: {
                    'X-CSRF-Token': this.getToken()
                },
                beforeSend: function(xhr, settings) {
                    // Log AJAX requests in development
                    if (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1') {
                        console.log('AJAX Request:', settings.type, settings.url);
                    }
                }
            });
        }
    };

    // Form handling
    BlackNet.forms = {
        init: function() {
            this.bindEvents();
            this.setupValidation();
        },

        bindEvents: function() {
            // Auto-hide alerts after 5 seconds
            setTimeout(function() {
                $('.alert').fadeOut('slow');
            }, 5000);

            // Form submission with loading states
            $('form').on('submit', function(e) {
                const $form = $(this);
                const $submitBtn = $form.find('button[type="submit"]');

                if ($submitBtn.length && !$submitBtn.hasClass('no-loading')) {
                    $submitBtn.prop('disabled', true);
                    const originalText = $submitBtn.html();
                    $submitBtn.html('<i class="fas fa-spinner fa-spin"></i> Processing...');

                    // Re-enable button after 10 seconds (fallback)
                    setTimeout(function() {
                        $submitBtn.prop('disabled', false).html(originalText);
                    }, 10000);
                }
            });
        },

        setupValidation: function() {
            // Add Bootstrap validation classes
            $('form').on('submit', function(e) {
                if (!this.checkValidity()) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                $(this).addClass('was-validated');
            });
        }
    };

    // Password strength indicator
    BlackNet.password = {
        init: function() {
            this.bindPasswordToggle();
            this.bindPasswordStrength();
        },

        bindPasswordToggle: function() {
            $(document).on('click', '.password-toggle', function() {
                const $input = $(this).siblings('input[type="password"], input[type="text"]');
                const $icon = $(this).find('i');

                if ($input.attr('type') === 'password') {
                    $input.attr('type', 'text');
                    $icon.removeClass('fa-eye').addClass('fa-eye-slash');
                } else {
                    $input.attr('type', 'password');
                    $icon.removeClass('fa-eye-slash').addClass('fa-eye');
                }
            });
        },

        bindPasswordStrength: function() {
            $(document).on('input', 'input[type="password"]', function() {
                const password = $(this).val();
                const $indicator = $(this).siblings('.password-strength');

                if ($indicator.length) {
                    const strength = this.calculateStrength(password);
                    this.updateStrengthIndicator($indicator, strength);
                }
            }.bind(this));
        },

        calculateStrength: function(password) {
            let score = 0;

            if (password.length >= 8) score++;
            if (password.match(/[a-z]/)) score++;
            if (password.match(/[A-Z]/)) score++;
            if (password.match(/[0-9]/)) score++;
            if (password.match(/[^a-zA-Z0-9]/)) score++;

            return score;
        },

        updateStrengthIndicator: function($indicator, strength) {
            const levels = ['Very Weak', 'Weak', 'Fair', 'Good', 'Strong'];
            const colors = ['#dc3545', '#fd7e14', '#ffc107', '#20c997', '#28a745'];

            $indicator.text(levels[strength - 1] || 'Very Weak');
            $indicator.css('color', colors[strength - 1] || colors[0]);
        }
    };

    // Real-time features
    BlackNet.realtime = {
        init: function() {
            if (typeof(EventSource) !== "undefined") {
                this.setupEventSource();
            }
        },

        setupEventSource: function() {
            // Setup Server-Sent Events for real-time updates
            if (window.location.pathname.startsWith('/dashboard')) {
                const eventSource = new EventSource('/api/events');

                eventSource.onmessage = function(event) {
                    const data = JSON.parse(event.data);
                    BlackNet.realtime.handleEvent(data);
                };

                eventSource.onerror = function(event) {
                    console.error('EventSource error:', event);
                    eventSource.close();
                };
            }
        },

        handleEvent: function(data) {
            // Handle real-time events
            switch (data.type) {
                case 'stats_update':
                    this.updateStats(data.stats);
                    break;
                case 'notification':
                    this.showNotification(data.message);
                    break;
                case 'security_alert':
                    this.showSecurityAlert(data.alert);
                    break;
            }
        },

        updateStats: function(stats) {
            // Update dashboard statistics
            Object.keys(stats).forEach(function(key) {
                const element = document.getElementById('stat-' + key);
                if (element) {
                    element.textContent = stats[key];
                }
            });
        },

        showNotification: function(message) {
            // Show toast notification
            this.showToast('info', message);
        },

        showSecurityAlert: function(alert) {
            // Show security alert
            this.showToast('warning', alert.message);
        },

        showToast: function(type, message) {
            const toastHtml = `
                <div class="toast align-items-center text-white bg-${type} border-0" role="alert">
                    <div class="d-flex">
                        <div class="toast-body">
                            ${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `;

            const $toast = $(toastHtml);
            $('.toast-container').append($toast);

            const toast = new bootstrap.Toast($toast[0]);
            toast.show();

            $toast.on('hidden.bs.toast', function() {
                $toast.remove();
            });
        }
    };

    // Security features
    BlackNet.security = {
        init: function() {
            this.setupSecureForms();
            this.monitorSuspiciousActivity();
        },

        setupSecureForms: function() {
            // Add additional security to forms
            $('form').each(function() {
                const $form = $(this);

                // Add honeypot field
                if (!$form.find('.honeypot').length) {
                    $form.append('<input type="text" class="honeypot" name="website_url" style="display:none;">');
                }

                // Add timing field
                if (!$form.find('.timing').length) {
                    $form.append('<input type="hidden" class="timing" name="form_timing" value="' + Date.now() + '">');
                }
            });

            // Check for bots filling honeypot
            $('form').on('submit', function(e) {
                const $honeypot = $(this).find('.honeypot');
                if ($honeypot.val().length > 0) {
                    e.preventDefault();
                    console.warn('Bot detected via honeypot');
                    return false;
                }

                // Check form submission timing (too fast = likely bot)
                const timing = $(this).find('.timing').val();
                if (Date.now() - timing < 1000) {
                    e.preventDefault();
                    console.warn('Form submitted too quickly');
                    return false;
                }
            });
        },

        monitorSuspiciousActivity: function() {
            // Monitor for suspicious patterns
            let keystrokeCount = 0;
            let lastKeystrokeTime = Date.now();

            $(document).on('keydown', function(e) {
                keystrokeCount++;
                const currentTime = Date.now();

                // Check for rapid keystrokes (potential bot)
                if (currentTime - lastKeystrokeTime < 50) {
                    console.warn('Suspicious keystroke pattern detected');
                }

                lastKeystrokeTime = currentTime;

                // Reset counter every minute
                setTimeout(function() {
                    keystrokeCount = 0;
                }, 60000);
            });
        }
    };

    // Educational features
    BlackNet.education = {
        init: function() {
            this.setupTooltips();
            this.setupProgressTracking();
        },

        setupTooltips: function() {
            // Initialize Bootstrap tooltips
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        },

        setupProgressTracking: function() {
            // Track educational progress
            $('.educational-content').on('click', '.module-link', function(e) {
                const moduleId = $(this).data('module');
                BlackNet.education.trackProgress(moduleId);
            });
        },

        trackProgress: function(moduleId) {
            // Send progress to server
            $.post('/api/education/progress', {
                module_id: moduleId,
                progress: 100
            }).done(function(response) {
                if (response.success) {
                    BlackNet.realtime.showToast('success', 'Progress saved!');
                }
            });
        }
    };

    // Utility functions
    BlackNet.utils = {
        escapeHtml: function(text) {
            const map = {
                '&': '&',
                '<': '<',
                '>': '>',
                '"': '"',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, function(m) { return map[m]; });
        },

        formatNumber: function(num) {
            return new Intl.NumberFormat().format(num);
        },

        formatDate: function(date) {
            return new Intl.DateTimeFormat('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            }).format(new Date(date));
        },

        debounce: function(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        },

        throttle: function(func, limit) {
            let inThrottle;
            return function() {
                const args = arguments;
                const context = this;
                if (!inThrottle) {
                    func.apply(context, args);
                    inThrottle = true;
                    setTimeout(() => inThrottle = false, limit);
                }
            };
        }
    };

    // Initialize application when DOM is ready
    $(document).ready(function() {
        BlackNet.csrf.setupAjax();
        BlackNet.forms.init();
        BlackNet.password.init();
        BlackNet.realtime.init();
        BlackNet.security.init();
        BlackNet.education.init();

        // Log initialization
        if (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1') {
            console.log('BlackNet v2 JavaScript initialized');
        }
    });

    // Handle browser security events
    window.addEventListener('securitypolicyviolation', function(e) {
        console.error('CSP Violation:', e);
    });

    window.addEventListener('beforeunload', function(e) {
        // Warn about unsaved changes
        if ($('form').hasClass('has-changes')) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
        }
    });

})();