// CSC418 Assignment 3 - build, deploy and test pipeline (Git + Pipeline + Docker Pipeline plugins)
pipeline {
    agent any

    triggers {
        githubPush()          // fired by the GitHub webhook
    }

    options {
        timestamps()
        disableConcurrentBuilds()                 // one deployment on fixed ports, so one build at a time
        timeout(time: 25, unit: 'MINUTES')
    }

    environment {
        COMPOSE_FILE    = 'docker-compose.jenkins.yml'
        COMPOSE_PROJECT = 'a2ci'
        APP_URL         = 'http://localhost:8200'
        TEST_REPO       = 'https://github.com/abdulbasit5844/devops-pipeline-tests.git'
        TEST_IMAGE      = 'markhobson/maven-chrome:jdk-21'   // Maven + JDK + Chrome + ChromeDriver
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
                script {
                    // The collaborator who made the push receives the test results.
                    // The address is read from the commit and is never hard-coded.
                    env.PUSHER_EMAIL = sh(script: "git log -1 --pretty=format:%ae", returnStdout: true).trim()
                    env.PUSHER_NAME  = sh(script: "git log -1 --pretty=format:%an", returnStdout: true).trim()
                    env.COMMIT_MSG   = sh(script: "git log -1 --pretty=format:%s",  returnStdout: true).trim()
                    env.COMMIT_ID    = sh(script: "git log -1 --pretty=format:%h",  returnStdout: true).trim()
                    // EC2 metadata service: the public IP changes whenever the instance is stopped and started.
                    env.PUBLIC_IP    = sh(returnStdout: true, script: '''
                        T=$(curl -s -X PUT http://169.254.169.254/latest/api/token -H "X-aws-ec2-metadata-token-ttl-seconds: 60")
                        curl -s -H "X-aws-ec2-metadata-token: $T" http://169.254.169.254/latest/meta-data/public-ipv4
                    ''').trim()
                }
            }
        }

        stage('Lint PHP in container') {
            steps {
                script {
                    docker.image('php:8.2-cli').inside {
                        sh 'for f in app/*.php; do php -l "$f"; done'
                    }
                }
            }
        }

        stage('Deploy with docker compose') {
            steps {
                sh '''
                    docker compose -p ${COMPOSE_PROJECT} -f ${COMPOSE_FILE} pull web || true
                    docker compose -p ${COMPOSE_PROJECT} -f ${COMPOSE_FILE} up -d --force-recreate
                '''
            }
        }

        stage('Verify') {
            steps {
                sh '''
                    for i in $(seq 1 30); do
                        if curl -fs ${APP_URL}/health.php; then echo; exit 0; fi
                        sleep 5
                    done
                    echo "Application did not become healthy"; exit 1
                '''
            }
        }

        stage('Test') {
            steps {
                // Selenium tests live in their own repository.
                dir('selenium-tests') {
                    git url: env.TEST_REPO, branch: 'master', changelog: false, poll: false
                }
                script {
                    // Headless Chrome runs inside the container; host networking lets it reach the app on :8200.
                    docker.image(env.TEST_IMAGE).inside('--entrypoint= --network host --shm-size=512m -e HOME=/tmp') {
                        dir('selenium-tests') {
                            sh 'mvn -B -ntp -Duser.home=/tmp -Dmaven.repo.local=$WORKSPACE/.m2 -DbaseUrl=$APP_URL clean test'
                        }
                    }
                }
            }
            post {
                always {
                    script {
                        def r = junit testResults: 'selenium-tests/target/surefire-reports/*.xml', allowEmptyResults: true
                        env.TEST_SUMMARY = "Total ${r.totalCount}, Passed ${r.passCount}, Failed ${r.failCount}, Skipped ${r.skipCount}"
                        if (fileExists('selenium-tests/target/test-results.txt')) {
                            env.TEST_DETAILS = readFile('selenium-tests/target/test-results.txt').trim()
                        }
                    }
                }
            }
        }
    }

    post {
        always {
            emailext(
                to: "${env.PUSHER_EMAIL}",
                subject: "[Jenkins] ${env.JOB_NAME} #${env.BUILD_NUMBER}: ${currentBuild.currentResult} (${env.TEST_SUMMARY ?: 'tests did not run'})",
                mimeType: 'text/plain',
                attachLog: currentBuild.currentResult != 'SUCCESS',
                body: """Hello ${env.PUSHER_NAME},

Your push to ${env.JOB_NAME} has been built, deployed and tested.

Result : ${currentBuild.currentResult}
Commit : ${env.COMMIT_ID} ${env.COMMIT_MSG}
App    : http://${env.PUBLIC_IP}:8200
Build  : ${env.BUILD_URL}

Selenium test results
---------------------
${env.TEST_SUMMARY ?: 'The test stage did not run because an earlier stage failed.'}

${env.TEST_DETAILS ?: 'No individual test results were produced.'}

-- Jenkins on AWS EC2
"""
            )
        }
    }
}
