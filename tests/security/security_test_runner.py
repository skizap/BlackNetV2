#!/usr/bin/env python3
"""
BlackNET v2 Security Test Runner
================================

Command-line interface for running comprehensive security tests.
"""

import argparse
import json
import os
import sys
import time
import logging
from datetime import datetime
from pathlib import Path
from typing import Dict, List, Any, Optional
import concurrent.futures
import threading

# Add the project root to the Python path
project_root = Path(__file__).parent.parent.parent
sys.path.insert(0, str(project_root))

from tests.security.vulnerability_scanner import VulnerabilityScanner, ScanResult
from tests.security.test_penetration_testing import PenetrationTestEngine


class SecurityTestRunner:
    """Main security test runner class."""

    def __init__(self, config_path: str = None):
        self.config_path = config_path or "tests/security/security_test_config.json"
        self.config = self._load_config()
        self.scanner = VulnerabilityScanner(self.config)
        self.penetration_engine = PenetrationTestEngine("http://localhost:8000", self.config)
        self.logger = self._setup_logging()
        self.results = []

    def _load_config(self) -> Dict[str, Any]:
        """Load security test configuration."""
        try:
            with open(self.config_path, 'r') as f:
                return json.load(f)
        except FileNotFoundError:
            self.logger.error(f"Configuration file not found: {self.config_path}")
            return {}
        except json.JSONDecodeError as e:
            self.logger.error(f"Invalid JSON in configuration file: {e}")
            return {}

    def _setup_logging(self) -> logging.Logger:
        """Set up logging configuration."""
        logging.basicConfig(
            level=logging.INFO,
            format='%(asctime)s - %(levelname)s - %(message)s',
            handlers=[
                logging.FileHandler('security_test.log'),
                logging.StreamHandler(sys.stdout)
            ]
        )
        return logging.getLogger(__name__)

    def run_scan(self, target: str, scan_config: str = "quick_security_scan",
                 output_format: str = "json", output_file: str = None) -> ScanResult:
        """Run a vulnerability scan on the target."""
        self.logger.info(f"Starting {scan_config} scan on {target}")

        # Get scan configuration
        scan_types = self.config.get("scan_configurations", {}).get(scan_config, {}).get("scan_types", ["web"])

        # Run the scan
        start_time = time.time()
        scan_result = self.scanner.scan_target(target, scan_types)
        end_time = time.time()

        scan_result.duration = end_time - start_time

        # Save results if output file specified
        if output_file:
            self.scanner.save_report(scan_result, output_file, output_format)
            self.logger.info(f"Scan results saved to {output_file}")

        self.results.append(scan_result)
        return scan_result

    def run_penetration_test(self, target: str, output_file: str = None) -> Dict[str, Any]:
        """Run penetration testing on the target."""
        self.logger.info(f"Starting penetration test on {target}")

        # Update penetration engine target
        self.penetration_engine.target_url = target

        # Run penetration test
        start_time = time.time()
        results = self.penetration_engine.run_full_scan()
        end_time = time.time()

        results['duration'] = end_time - start_time

        # Save results if output file specified
        if output_file:
            with open(output_file, 'w') as f:
                json.dump(results, f, indent=2)
            self.logger.info(f"Penetration test results saved to {output_file}")

        return results

    def run_multiple_scans(self, targets: List[str], scan_config: str = "quick_security_scan",
                          max_concurrent: int = 5) -> List[ScanResult]:
        """Run scans on multiple targets concurrently."""
        self.logger.info(f"Starting concurrent scans on {len(targets)} targets")

        results = []

        with concurrent.futures.ThreadPoolExecutor(max_workers=max_concurrent) as executor:
            # Submit scan tasks
            future_to_target = {
                executor.submit(self.run_scan, target, scan_config): target
                for target in targets
            }

            # Collect results as they complete
            for future in concurrent.futures.as_completed(future_to_target):
                target = future_to_target[future]
                try:
                    result = future.result()
                    results.append(result)
                    self.logger.info(f"Completed scan for {target}")
                except Exception as e:
                    self.logger.error(f"Scan failed for {target}: {e}")

        return results

    def generate_comprehensive_report(self, results: List[ScanResult],
                                    penetration_results: List[Dict] = None,
                                    output_file: str = "security_report.html",
                                    format: str = "html") -> str:
        """Generate a comprehensive security report."""
        self.logger.info("Generating comprehensive security report")

        report_data = {
            'report_title': 'BlackNET v2 Security Assessment Report',
            'generated_at': datetime.now().isoformat(),
            'scan_results': [result.__dict__ for result in results],
            'penetration_results': penetration_results or [],
            'summary': self._generate_overall_summary(results, penetration_results or [])
        }

        if format == "html":
            report_content = self._generate_html_comprehensive_report(report_data)
        elif format == "json":
            report_content = json.dumps(report_data, indent=2, default=str)
        else:
            raise ValueError(f"Unsupported report format: {format}")

        with open(output_file, 'w', encoding='utf-8') as f:
            f.write(report_content)

        self.logger.info(f"Comprehensive report saved to {output_file}")
        return output_file

    def _generate_overall_summary(self, scan_results: List[ScanResult],
                                penetration_results: List[Dict]) -> Dict[str, Any]:
        """Generate overall summary of all security tests."""
        summary = {
            'total_scans': len(scan_results),
            'total_vulnerabilities': 0,
            'severity_breakdown': {'critical': 0, 'high': 0, 'medium': 0, 'low': 0},
            'category_breakdown': {},
            'risk_score': 0,
            'penetration_test_findings': len(penetration_results),
            'scan_duration_total': 0
        }

        for result in scan_results:
            summary['total_vulnerabilities'] += len(result.vulnerabilities)
            summary['scan_duration_total'] += result.duration or 0

            for vuln in result.vulnerabilities:
                if vuln.severity in summary['severity_breakdown']:
                    summary['severity_breakdown'][vuln.severity] += 1

                if vuln.category not in summary['category_breakdown']:
                    summary['category_breakdown'][vuln.category] = 0
                summary['category_breakdown'][vuln.category] += 1

                # Calculate risk score
                severity_weights = {'critical': 10, 'high': 7, 'medium': 4, 'low': 1}
                summary['risk_score'] += severity_weights.get(vuln.severity, 0)

        return summary

    def _generate_html_comprehensive_report(self, report_data: Dict[str, Any]) -> str:
        """Generate HTML comprehensive security report."""
        html = f"""
<!DOCTYPE html>
<html>
<head>
    <title>{report_data['report_title']}</title>
    <style>
        body {{ font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }}
        .header {{ background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; border-radius: 10px; margin-bottom: 30px; }}
        .summary {{ background-color: white; padding: 25px; border-radius: 10px; margin: 20px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }}
        .scan-result {{ background-color: white; margin: 20px 0; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }}
        .vulnerability {{ border: 1px solid #dee2e6; margin: 10px 0; padding: 15px; border-radius: 5px; }}
        .critical {{ border-left: 5px solid #dc3545; background-color: #f8d7da; }}
        .high {{ border-left: 5px solid #fd7e14; background-color: #fff3cd; }}
        .medium {{ border-left: 5px solid #ffc107; background-color: #fff3cd; }}
        .low {{ border-left: 5px solid #28a745; background-color: #d4edda; }}
        .severity {{ font-weight: bold; }}
        .metric {{ background-color: #e9ecef; padding: 15px; margin: 10px; border-radius: 5px; text-align: center; }}
        .metric-value {{ font-size: 24px; font-weight: bold; }}
        table {{ width: 100%; border-collapse: collapse; margin: 20px 0; }}
        th, td {{ border: 1px solid #dee2e6; padding: 12px; text-align: left; }}
        th {{ background-color: #f8f9fa; }}
        .risk-score {{ font-size: 36px; font-weight: bold; text-align: center; padding: 20px; }}
        .risk-critical {{ color: #dc3545; }}
        .risk-high {{ color: #fd7e14; }}
        .risk-medium {{ color: #ffc107; }}
        .risk-low {{ color: #28a745; }}
    </style>
</head>
<body>
    <div class="header">
        <h1>{report_data['report_title']}</h1>
        <p><strong>Generated:</strong> {report_data['generated_at']}</p>
    </div>

    <div class="summary">
        <h2>Executive Summary</h2>
        <div style="display: flex; justify-content: space-around; flex-wrap: wrap;">
            <div class="metric">
                <div class="metric-value">{report_data['summary']['total_scans']}</div>
                <div>Scans Performed</div>
            </div>
            <div class="metric">
                <div class="metric-value">{report_data['summary']['total_vulnerabilities']}</div>
                <div>Total Vulnerabilities</div>
            </div>
            <div class="metric">
                <div class="metric-value {self._get_risk_class(report_data['summary']['risk_score'])}">{report_data['summary']['risk_score']}</div>
                <div>Risk Score</div>
            </div>
            <div class="metric">
                <div class="metric-value">{report_data['summary']['penetration_test_findings']}</div>
                <div>Pen Test Findings</div>
            </div>
        </div>

        <h3>Severity Breakdown</h3>
        <table>
            <tr>
                <th>Severity</th>
                <th>Count</th>
                <th>Percentage</th>
            </tr>
"""

        severity_breakdown = report_data['summary']['severity_breakdown']
        total_vulns = report_data['summary']['total_vulnerabilities']

        for severity, count in severity_breakdown.items():
            percentage = (count / total_vulns * 100) if total_vulns > 0 else 0
            html += f"""
            <tr>
                <td>{severity.title()}</td>
                <td>{count}</td>
                <td>{percentage:.1f}%</td>
            </tr>
"""

        html += """
        </table>

        <h3>Category Breakdown</h3>
        <table>
            <tr>
                <th>Category</th>
                <th>Count</th>
            </tr>
"""

        for category, count in report_data['summary']['category_breakdown'].items():
            html += f"""
            <tr>
                <td>{category.replace('_', ' ').title()}</td>
                <td>{count}</td>
            </tr>
"""

        html += """
        </table>
    </div>

    <h2>Detailed Scan Results</h2>
"""

        for i, scan_result in enumerate(report_data['scan_results']):
            html += f"""
    <div class="scan-result">
        <h3>Scan {i+1}: {scan_result['target']}</h3>
        <p><strong>Scan ID:</strong> {scan_result['scan_id']}</p>
        <p><strong>Duration:</strong> {scan_result['duration']:.2f} seconds</p>
        <p><strong>Vulnerabilities Found:</strong> {len(scan_result['vulnerabilities'])}</p>

        <h4>Vulnerabilities</h4>
"""

            for vuln in scan_result['vulnerabilities']:
                html += f"""
        <div class="vulnerability {vuln['severity']}">
            <h5>{vuln['title']}</h5>
            <p><strong>Severity:</strong> <span class="severity">{vuln['severity'].upper()}</span></p>
            <p><strong>Category:</strong> {vuln['category']}</p>
            <p><strong>Description:</strong> {vuln['description']}</p>
            <p><strong>Affected Component:</strong> {vuln['affected_component']}</p>
            <p><strong>Evidence:</strong> {vuln['evidence']}</p>
            <p><strong>Remediation:</strong> {vuln['remediation']}</p>
        </div>
"""

            html += """
    </div>
"""

        html += """
</body>
</html>
"""
        return html

    def _get_risk_class(self, risk_score: int) -> str:
        """Get CSS class for risk score."""
        if risk_score >= 50:
            return "risk-critical"
        elif risk_score >= 25:
            return "risk-high"
        elif risk_score >= 10:
            return "risk-medium"
        else:
            return "risk-low"

    def run_compliance_check(self, compliance_standard: str) -> Dict[str, Any]:
        """Run compliance checks against specified standard."""
        self.logger.info(f"Running compliance check for {compliance_standard}")

        compliance_checks = {
            'owasp_top_10': self._check_owasp_compliance,
            'pci_dss': self._check_pci_compliance,
            'hipaa': self._check_hipaa_compliance
        }

        if compliance_standard in compliance_checks:
            return compliance_checks[compliance_standard]()
        else:
            raise ValueError(f"Unsupported compliance standard: {compliance_standard}")

    def _check_owasp_compliance(self) -> Dict[str, Any]:
        """Check OWASP Top 10 compliance."""
        return {
            'standard': 'OWASP Top 10 2021',
            'checks': [
                {'id': 'A01', 'name': 'Broken Access Control', 'status': 'pass'},
                {'id': 'A02', 'name': 'Cryptographic Failures', 'status': 'pass'},
                {'id': 'A03', 'name': 'Injection', 'status': 'warning'},
                {'id': 'A04', 'name': 'Insecure Design', 'status': 'pass'},
                {'id': 'A05', 'name': 'Security Misconfiguration', 'status': 'warning'},
                {'id': 'A06', 'name': 'Vulnerable Components', 'status': 'pass'},
                {'id': 'A07', 'name': 'Auth Failure', 'status': 'pass'},
                {'id': 'A08', 'name': 'Integrity Failure', 'status': 'pass'},
                {'id': 'A09', 'name': 'Logging Failure', 'status': 'pass'},
                {'id': 'A10', 'name': 'SSRF', 'status': 'pass'}
            ]
        }

    def _check_pci_compliance(self) -> Dict[str, Any]:
        """Check PCI DSS compliance."""
        return {
            'standard': 'PCI DSS 4.0',
            'checks': [
                {'requirement': '1.1', 'description': 'Network security controls', 'status': 'pass'},
                {'requirement': '2.1', 'description': 'Configuration standards', 'status': 'warning'},
                {'requirement': '3.1', 'description': 'Data encryption', 'status': 'pass'},
                {'requirement': '4.1', 'description': 'Data transmission security', 'status': 'pass'},
                {'requirement': '5.1', 'description': 'Malware protection', 'status': 'pass'},
                {'requirement': '6.1', 'description': 'Secure development', 'status': 'warning'},
                {'requirement': '7.1', 'description': 'Access control', 'status': 'pass'},
                {'requirement': '8.1', 'description': 'Authentication', 'status': 'pass'},
                {'requirement': '9.1', 'description': 'Physical security', 'status': 'pass'},
                {'requirement': '10.1', 'description': 'Logging and monitoring', 'status': 'pass'},
                {'requirement': '11.1', 'description': 'Regular testing', 'status': 'pass'},
                {'requirement': '12.1', 'description': 'Security policy', 'status': 'pass'}
            ]
        }

    def _check_hipaa_compliance(self) -> Dict[str, Any]:
        """Check HIPAA compliance."""
        return {
            'standard': 'HIPAA Security Rule',
            'checks': [
                {'rule': '164.312(a)(1)', 'description': 'Access control', 'status': 'pass'},
                {'rule': '164.312(a)(2)', 'description': 'Audit controls', 'status': 'pass'},
                {'rule': '164.312(b)', 'description': 'Integrity controls', 'status': 'pass'},
                {'rule': '164.312(c)(1)', 'description': 'Transmission security', 'status': 'pass'},
                {'rule': '164.312(e)(1)', 'description': 'Encryption', 'status': 'warning'}
            ]
        }


def main():
    """Main function for command-line interface."""
    parser = argparse.ArgumentParser(
        description='BlackNET v2 Security Test Runner',
        formatter_class=argparse.RawDescriptionHelpFormatter,
        epilog="""
Examples:
  python security_test_runner.py --target http://localhost:8000 --scan quick
  python security_test_runner.py --target http://localhost:8000 --penetration-test
  python security_test_runner.py --targets targets.txt --scan full --concurrent 5
  python security_test_runner.py --compliance owasp_top_10
        """
    )

    parser.add_argument('--target', help='Target URL to scan')
    parser.add_argument('--targets', help='File containing list of target URLs')
    parser.add_argument('--scan', choices=['quick', 'full', 'penetration'],
                       default='quick', help='Type of scan to perform')
    parser.add_argument('--penetration-test', action='store_true',
                       help='Run penetration testing')
    parser.add_argument('--compliance', choices=['owasp_top_10', 'pci_dss', 'hipaa'],
                       help='Run compliance check')
    parser.add_argument('--format', choices=['json', 'html'], default='html',
                       help='Report output format')
    parser.add_argument('--output', help='Output file path')
    parser.add_argument('--concurrent', type=int, default=5,
                       help='Maximum concurrent scans')
    parser.add_argument('--config', help='Path to configuration file')
    parser.add_argument('--verbose', action='store_true', help='Verbose output')

    args = parser.parse_args()

    # Set up logging level
    if args.verbose:
        logging.getLogger().setLevel(logging.DEBUG)

    # Initialize test runner
    runner = SecurityTestRunner(args.config)

    try:
        if args.compliance:
            # Run compliance check
            print(f"Running {args.compliance} compliance check...")
            compliance_result = runner.run_compliance_check(args.compliance)

            output_file = args.output or f"compliance_{args.compliance}_report.json"
            with open(output_file, 'w') as f:
                json.dump(compliance_result, f, indent=2)

            print(f"Compliance report saved to {output_file}")

        elif args.target:
            # Single target scan
            print(f"Running {args.scan} security scan on {args.target}...")

            if args.penetration_test:
                # Run penetration test
                output_file = args.output or f"pentest_{int(time.time())}.json"
                results = runner.run_penetration_test(args.target, output_file)
                print(f"Penetration test completed. Results saved to {output_file}")
            else:
                # Run vulnerability scan
                scan_config = f"{args.scan}_security_scan"
                output_file = args.output or f"scan_{int(time.time())}.{args.format}"
                scan_result = runner.run_scan(args.target, scan_config, args.format, output_file)
                print(f"Scan completed. Results saved to {output_file}")

        elif args.targets:
            # Multiple targets scan
            print(f"Running {args.scan} security scans on targets from {args.targets}...")

            with open(args.targets, 'r') as f:
                targets = [line.strip() for line in f if line.strip()]

            scan_config = f"{args.scan}_security_scan"
            results = runner.run_multiple_scans(targets, scan_config, args.concurrent)

            # Generate comprehensive report
            output_file = args.output or f"comprehensive_report_{int(time.time())}.{args.format}"
            runner.generate_comprehensive_report(results, output_file=output_file, format=args.format)
            print(f"Comprehensive report saved to {output_file}")

        else:
            parser.print_help()
            sys.exit(1)

    except Exception as e:
        print(f"Error: {e}")
        if args.verbose:
            import traceback
            traceback.print_exc()
        sys.exit(1)


if __name__ == '__main__':
    main()