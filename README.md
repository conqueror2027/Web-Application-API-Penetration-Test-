# Web Application & API Penetration Testing – Horizon University Portal

This project is a security test of the **Horizon University Portal**, a web application used by students and administrators.

We tested the application and its API for security weaknesses and found **7 high-severity vulnerabilities**. For each one, we documented the attack, fixed the code, and tested again to confirm the fix works.

The testing was done on a local environment (localhost) only.

## Final Report

📄 [Penetration-Testing-Report.pdf](Penetration-Testing-Report.pdf) – the full security assessment report (executive summary, scope, detailed findings, recommendations, and retest summary).

## Repository Contents

| Item | Description |
|------|-------------|
| `Penetration-Testing-Report.pdf` | Final penetration testing report. |
| `Bugs/` | Vulnerability reports **before remediation** (original findings and exploitation evidence). |
| `Bugs_Fixed/` | Reports **after remediation** (implemented fixes and retest results). |
| `Code_Before_Remediation/` | Application source code **before the fixes** (contains the vulnerabilities). |
| `Code_After_Remediation/` | Application source code **after the fixes** (remediated version). |
| `DEPI_Project.pdf` | Project document. |

## Findings Covered

| ID | Finding | Category |
|----|---------|----------|
| F-01 | Reflected Cross-Site Scripting (XSS) | Injection / XSS |
| F-02 | Stored Cross-Site Scripting (XSS) | Injection / XSS |
| F-03 | Privilege Escalation through Client-Side Role Manipulation | Broken Access Control |
| F-04 | Unauthorized Access to Administrative Functions via Forced Browsing | Broken Access Control |
| F-05 | Insecure Direct Object Reference (IDOR) | Broken Access Control |
| F-06 | Unauthorized API Access – Student and Grades Data Disclosure | Broken Access Control / Sensitive Data Exposure |
| F-07 | SQL Injection in Student Login API | Injection (CWE-89) |

All seven findings were remediated and retested successfully (**PASS**) for the documented test cases.

## Disclaimer

The code in `Code_Before_Remediation/` is intentionally vulnerable and is provided for **educational purposes only**. Run it only in a local, isolated test environment and never deploy it to a production system.
