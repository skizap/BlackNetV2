# BlackNET v2 Security Testing Framework

A comprehensive security testing framework for BlackNET v2 that includes automated vulnerability scanning, penetration testing, and compliance checking.

## Overview

This security testing framework provides:

- **Automated Vulnerability Scanning**: Comprehensive web application security testing
- **Penetration Testing**: Advanced security testing with aggressive payloads
- **Compliance Checking**: OWASP Top 10, PCI DSS, and HIPAA compliance validation
- **Multi-format Reporting**: JSON, XML, and HTML report generation
- **Concurrent Scanning**: Multi-target scanning with configurable concurrency
- **Configurable Testing**: Customizable test configurations and payloads

## Components

### 1. Vulnerability Scanner (`vulnerability_scanner.py`)
- Comprehensive web application vulnerability scanner
- Tests for SQL injection, XSS, CSRF, directory traversal, and more
- SSL/TLS configuration analysis
- Security headers validation
- Information disclosure detection

### 2. Penetration Testing Engine (`test_penetration_testing.py`)
- Advanced penetration testing capabilities
- Automated payload injection and testing
- Vulnerability exploitation attempts
- Comprehensive security assessment

### 3. Security Test Runner (`security_test_runner.py`)
- Command-line interface for running security tests
- Multi-target scanning support
- Comprehensive report generation
- Compliance checking integration

### 4. Configuration (`security_test_config.json`)
- Comprehensive test configuration
- Customizable payloads and test cases
- Environment-specific settings
- Compliance requirements

## Installation

1. Ensure Python 3.7+ is installed
2. Install required dependencies:
```bash
pip install requests urllib3
```

## Usage

### Command Line Interface

The security test runner provides a comprehensive CLI for running various types of security tests:

```bash
# Quick security scan
python tests/security/security_test_runner.py --target http://localhost:8000 --scan quick

# Full security assessment
python tests/security/security_test_runner.py --target http://localhost:8000 --scan full

# Penetration testing
python tests/security/security_test_runner.py --target http://localhost:8000 --penetration-test

# Multi-target scanning
python tests/security/security_test_runner.py --targets targets.txt --scan full --concurrent 5

# Compliance checking
python tests/security/security_test_runner.py --compliance owasp_top_10

# Generate HTML report
python tests/security/security_test_runner.py --target http://localhost:8000 --format html --output security_report.html
```

### Python API

You can also use the security testing framework programmatically:

```python
from tests.security.vulnerability_scanner import VulnerabilityScanner
from tests.security.test_penetration_testing import PenetrationTestEngine
from tests.security.security_test_runner import SecurityTestRunner

# Initialize scanner
scanner = VulnerabilityScanner()

# Run vulnerability scan
result = scanner.scan_target("http://localhost:8000", ["web", "ssl", "headers"])

# Generate report
scanner.save_report(result, "scan_report.html", "html")

# Run penetration test
engine = PenetrationTestEngine("http://localhost:8000")
pen_test_results = engine.run_full_scan()

# Use test runner for comprehensive testing
runner = SecurityTestRunner()
runner.run_scan("http://localhost:8000", "full_security_scan")
```

## Configuration

The framework uses a comprehensive JSON configuration file (`security_test_config.json`) that includes:

### Scan Configurations
- **quick_security_scan**: Fast security check for critical vulnerabilities
- **full_security_scan**: Complete security assessment
- **penetration_test**: Advanced penetration testing

### Target Environments
- **local_development**: Local development environment settings
- **staging_environment**: Staging environment configuration
- **production_environment**: Production environment (with safety limits)

### Vulnerability Checks
- SQL injection testing
- XSS vulnerability detection
- CSRF protection validation
- Directory traversal testing
- Command injection testing
- File upload security
- Authentication bypass testing
- Session management validation
- Input validation testing
- SSL/TLS configuration analysis
- Security headers validation
- Information disclosure detection

### Custom Payloads
- SQL injection payloads
- XSS attack vectors
- Directory traversal attempts
- Command injection payloads
- File upload test cases

## Security Tests Performed

### Web Application Security
- **SQL Injection**: Tests for database injection vulnerabilities
- **Cross-Site Scripting (XSS)**: Tests for script injection vulnerabilities
- **Cross-Site Request Forgery (CSRF)**: Tests for CSRF protection
- **Directory Traversal**: Tests for path traversal vulnerabilities
- **Command Injection**: Tests for system command injection
- **File Upload**: Tests for malicious file upload vulnerabilities
- **Authentication Bypass**: Tests for authentication weaknesses
- **Session Management**: Tests for session security issues
- **Input Validation**: Tests for input sanitization failures

### SSL/TLS Security
- **Protocol Analysis**: Checks for weak SSL/TLS protocols
- **Cipher Suite Validation**: Tests for weak cipher suites
- **Certificate Validation**: Checks certificate validity and strength
- **SSL Configuration**: Analyzes SSL/TLS configuration security

### Header Security
- **Security Headers**: Validates presence of security headers
- **Information Disclosure**: Checks for information leakage via headers
- **CORS Configuration**: Tests Cross-Origin Resource Sharing settings

### Network Security
- **Port Scanning**: Identifies open ports and services
- **Service Enumeration**: Detects running services
- **Vulnerability Mapping**: Maps network vulnerabilities

## Report Formats

### HTML Reports
- Comprehensive executive summary
- Detailed vulnerability descriptions
- Risk scoring and prioritization
- Remediation recommendations
- Visual charts and graphs

### JSON Reports
- Machine-readable format
- Detailed technical information
- Structured vulnerability data
- Integration-friendly format

### XML Reports
- Industry-standard format
- Detailed vulnerability information
- Compliance reporting support

## Compliance Support

The framework supports compliance checking for:

- **OWASP Top 10**: Web application security standards
- **PCI DSS**: Payment card industry security standards
- **HIPAA**: Healthcare information security requirements

## Risk Assessment

### Risk Scoring
- **Critical**: 50+ points - Immediate action required
- **High**: 25-49 points - High priority fixes
- **Medium**: 10-24 points - Medium priority fixes
- **Low**: 0-9 points - Low priority improvements

### Severity Classification
- **Critical**: Remote code execution, authentication bypass
- **High**: SQL injection, XSS, directory traversal
- **Medium**: Information disclosure, weak configurations
- **Low**: Best practice violations, minor issues

## Best Practices

### Running Security Tests
1. **Start with Quick Scans**: Use quick scans for initial assessment
2. **Progress to Full Scans**: Use full scans for comprehensive testing
3. **Use Penetration Testing**: Apply penetration testing for thorough validation
4. **Regular Testing**: Implement continuous security testing
5. **Monitor Results**: Track vulnerabilities and remediation progress

### Environment Considerations
- **Development**: Use aggressive testing with full payload sets
- **Staging**: Use comprehensive testing with realistic scenarios
- **Production**: Use limited testing with rate limiting and monitoring

### Safe Testing
- **Rate Limiting**: Implement appropriate rate limiting
- **Target Validation**: Ensure correct targets are being tested
- **Backup Systems**: Have backups before aggressive testing
- **Monitoring**: Monitor systems during testing
- **Incident Response**: Have incident response plans ready

## Integration

### CI/CD Integration
```yaml
# Example GitHub Actions workflow
- name: Security Testing
  run: |
    python tests/security/security_test_runner.py \
      --target ${{ secrets.TEST_TARGET }} \
      --scan quick \
      --format json \
      --output security_results.json
```

### Monitoring Integration
```python
# Example monitoring integration
import requests
import json

def send_security_alerts(scan_results):
    """Send security alerts to monitoring system."""
    webhook_url = "https://monitoring.example.com/webhook"

    for vulnerability in scan_results.vulnerabilities:
        if vulnerability.severity in ['critical', 'high']:
            alert_data = {
                'title': f"Security Alert: {vulnerability.title}",
                'severity': vulnerability.severity,
                'description': vulnerability.description,
                'remediation': vulnerability.remediation
            }

            requests.post(webhook_url, json=alert_data)
```

## Troubleshooting

### Common Issues

1. **Connection Errors**
   - Check target URL accessibility
   - Verify network connectivity
   - Check firewall settings

2. **False Positives**
   - Review vulnerability evidence
   - Check application logic
   - Validate with manual testing

3. **Performance Issues**
   - Reduce concurrent scans
   - Increase timeouts
   - Use targeted scanning

4. **Configuration Errors**
   - Validate JSON configuration
   - Check file permissions
   - Verify Python dependencies

### Debug Mode
Enable verbose logging for troubleshooting:

```bash
python tests/security/security_test_runner.py --target http://localhost:8000 --verbose
```

## Security Considerations

- **Ethical Testing**: Only test systems you have permission to test
- **Legal Compliance**: Ensure compliance with applicable laws and regulations
- **Data Protection**: Protect sensitive information discovered during testing
- **Responsible Disclosure**: Follow responsible disclosure practices
- **Documentation**: Maintain detailed testing documentation

## Contributing

To contribute to the security testing framework:

1. Follow the existing code structure
2. Add comprehensive tests for new features
3. Update documentation for changes
4. Ensure backward compatibility
5. Test thoroughly before submitting

## License

This security testing framework is part of the BlackNET v2 project and follows the same licensing terms.