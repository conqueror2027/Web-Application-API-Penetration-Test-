# Web Application & API Penetration Testing – Horizon University Portal

Security assessment of the Horizon University Portal (student and administrator web application with PHP API endpoints), tested on a local environment (localhost).

## Repository Contents

| Folder | Description |
|--------|-------------|
| `Bugs/` | Vulnerability reports **before remediation** (original findings and exploitation evidence). |
| `Bugs_Fixed/` | Reports **after remediation** (fixes and retest results). |
| `Code_Before_Remediation/` | Application source code **before the fixes** (contains the vulnerabilities). |
| `Code_After_Remediation/` | Application source code **after the fixes** (remediated version). |

## Findings Covered

1. Reflected Cross-Site Scripting (XSS)
2. Stored Cross-Site Scripting (XSS)
3. Privilege Escalation through Client-Side Role Manipulation
4. Unauthorized Access to Administrative Functions via Forced Browsing
5. Insecure Direct Object Reference (IDOR)
6. Unauthorized API Access
7. SQL Injection in Student Login API

## Disclaimer

The code in `Code_Before_Remediation/` is intentionally vulnerable and is provided for **educational purposes only**. Run it only in a local, isolated test environment and never deploy it to a production system.
