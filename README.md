# devops-pipeline

CSC418 DevOps: a containerized PHP + MariaDB employee directory (list, search, add, edit, delete),
deployed and tested by Jenkins on AWS EC2.

| Deployment | Compose file | Web | DB | Containers |
|------------|--------------|-----|----|------------|
| Docker Hub image (Assignment 2, Part I) | `docker-compose.yml` | `:8100` | `:3307` | `a2_web`, `a2_db` |
| Jenkins pipeline (Assignments 2 and 3) | `docker-compose.jenkins.yml` | `:8200` | `:3308` | `a2_ci_web`, `a2_ci_db` |

Selenium tests: [devops-pipeline-tests](https://github.com/abdulbasit5844/devops-pipeline-tests)

## Pipeline

A push to `master` fires the GitHub webhook and Jenkins runs the `Jenkinsfile`:

1. **Checkout**: fetch this repository and read the author's name and email from the commit.
2. **Lint**: check the PHP syntax in a `php:8.2-cli` container.
3. **Deploy**: start the web and database containers with Docker Compose.
4. **Verify**: wait until `health.php` confirms the database connection.
5. **Test**: fetch the test repository and run 20 Selenium tests in headless Chrome, inside the
   `markhobson/maven-chrome` container.
6. **Email**: send the test results to the author of the pushed commit.
