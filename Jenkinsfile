def outil(String image, String commande) {
    sh """
        docker run --rm --user "\$(id -u):\$(id -g)" \\
          -e HOME=/tmp -e COMPOSER_HOME=/tmp -e COMPOSER_CACHE_DIR="\$WORKSPACE/var/composer-cache" \\
          --mount "type=volume,src=jenkins_home,dst=\$WORKSPACE,volume-subpath=\${WORKSPACE#/var/jenkins_home/}" \\
          -w "\$WORKSPACE" ${image} ${commande}
    """
}

pipeline {
    agent any

    options {
        buildDiscarder(logRotator(numToKeepStr: '10'))
        disableConcurrentBuilds()
        skipDefaultCheckout()
        timeout(time: 60, unit: 'MINUTES')
    }

    environment {
        DOMAINE      = 'mediconnect.com'
        GITLEAKS_IMG = 'zricethezav/gitleaks:v8.30.1@sha256:c00b6bd0aeb3071cbcb79009cb16a60dd9e0a7c60e2be9ab65d25e6bc8abbb7f'
        COMPOSER_IMG = 'composer:2.11@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e'
        SEMGREP_IMG  = 'semgrep/semgrep:1.182.0@sha256:4a34048c04fef049f71665047f074cffb00cc3d89482f965a5cd151d589237af'
        TRIVY_IMG    = 'aquasec/trivy:0.76.1@sha256:790fd66d1697395d8693d1acaa1ea702406a20f109b6fc7bac8db623eca6c06c'
        ZAP_IMG      = 'zaproxy/zap-stable:2.17.0@sha256:9624669db72f54d86c4b46a7064518bd9bf79d8c61a4c31befa9923489f328af'
    }

    stages {

        stage('checkout') {
            steps {
                script {
                    env.GIT_COMMIT = checkout(scm).GIT_COMMIT
                }
            }
        }

        stage('security') {
            stages {
                stage('gitleaks') {
                    steps {
                        outil(env.GITLEAKS_IMG, 'git --redact --verbose .')
                    }
                }

                stage('sca') {
                    steps {
                        outil(env.COMPOSER_IMG, 'composer audit --locked --no-dev --abandoned=report')
                    }
                }

                stage('sast') {
                    steps {
                        outil(env.SEMGREP_IMG, 'semgrep scan --config p/php --config p/owasp-top-ten --exclude .github --exclude vendor --exclude var --exclude docker/jenkins --metrics=off --error .')
                    }
                }
            }
        }

        stage('test') {
            steps {
                sh 'docker build --target controles -t "mediconnect-ci:$GIT_COMMIT" .'
                sh '[ -f .env ] || cp .env.example .env'
                outil("mediconnect-ci:${env.GIT_COMMIT}", 'composer install --no-progress --prefer-dist --no-interaction --no-scripts')
                outil("mediconnect-ci:${env.GIT_COMMIT}", 'php vendor/bin/phpunit --testdox')
            }
        }

        stage('build') {
            steps {
                sh 'docker build --build-arg VERSION="$GIT_COMMIT" -t "mediconnect:$GIT_COMMIT" .'
            }
        }

        stage('scan') {
            steps {
                sh '''
                    mkdir -p sbom
                    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                      "$TRIVY_IMG" image --timeout 15m --quiet --format spdx-json "mediconnect:$GIT_COMMIT" > sbom/sbom.json
                    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                      "$TRIVY_IMG" image --timeout 15m --scanners vuln --severity HIGH,CRITICAL \
                      --exit-code 1 --ignore-unfixed --no-progress "mediconnect:$GIT_COMMIT"
                '''
            }
            post {
                always {
                    archiveArtifacts artifacts: 'sbom/sbom.json', allowEmptyArchive: true
                }
            }
        }

        stage('deploy') {
            steps {
                sh '''
                    mkdir -p var
                    bash docker/scripts/cd-backup-prod.sh > var/sauvegarde
                    bash docker/scripts/cd-prod-deploy.sh "mediconnect:$GIT_COMMIT" "$(cat var/sauvegarde)"
                '''
            }
        }

        stage('dast') {
            steps {
                sh 'bash docker/scripts/cd-dast.sh "https://$DOMAINE" zap-reports/zap.html'
            }
            post {
                always {
                    archiveArtifacts artifacts: 'zap-reports/zap.html', allowEmptyArchive: true
                }
                failure {
                    sh 'bash docker/scripts/cd-rollback.sh mediconnect:precedente "$(cat var/sauvegarde)"'
                }
            }
        }
    }

    post {
        always {
            sh 'docker image rm --force "mediconnect-ci:$GIT_COMMIT" || true; docker image prune --force --filter "until=168h"'
        }
    }
}
