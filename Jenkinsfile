def outil(String image, String commande, String rapport = '/dev/null') {
    sh """#!/bin/bash -ex
        set -o pipefail
        docker run --rm --user "\$(id -u):\$(id -g)" \\
          -e HOME=/tmp -e COMPOSER_HOME=/tmp -e COMPOSER_CACHE_DIR="\$WORKSPACE/var/composer-cache" \\
          --mount "type=volume,src=jenkins_home,dst=\$WORKSPACE,volume-subpath=\${WORKSPACE#/var/jenkins_home/}" \\
          -w "\$WORKSPACE" ${image} ${commande} 2>&1 | tee ${rapport}
    """
}

pipeline {
    agent any

    triggers {
        pollSCM('H/5 * * * *')
    }

    options {
        buildDiscarder(logRotator(numToKeepStr: '10'))
        disableConcurrentBuilds()
        skipDefaultCheckout()
        timeout(time: 60, unit: 'MINUTES')
    }

    environment {
        DOMAINE      = 'mediconnect.com'
        REGISTRE     = 'ghcr.io/noorzaghouani/mediconnect'
        GITLEAKS_IMG = 'zricethezav/gitleaks:v8.30.1@sha256:c00b6bd0aeb3071cbcb79009cb16a60dd9e0a7c60e2be9ab65d25e6bc8abbb7f'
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
                sh '''
                    git clean -ffdxq -e /vendor -e /var/composer-cache
                    mkdir -p var/rapports
                    git log -1 --format='%H%n%cI%n%s' > var/rapports/checkout.txt
                '''
            }
            post {
                always {
                    archiveArtifacts artifacts: 'var/rapports/checkout.txt', allowEmptyArchive: true
                }
            }
        }

        stage('security') {
            parallel {
                stage('gitleaks') {
                    steps {
                        outil(env.GITLEAKS_IMG, 'git --redact --verbose --no-color --no-banner --exit-code 1 --report-format json --report-path var/rapports/gitleaks.json .', 'var/rapports/gitleaks.txt')
                    }
                    post {
                        always {
                            archiveArtifacts artifacts: 'var/rapports/gitleaks.*', allowEmptyArchive: true
                        }
                    }
                }

                stage('sca') {
                    steps {
                        sh '''#!/bin/bash -ex
                            set -o pipefail
                            docker run --rm -v trivy-cache:/root/.cache/ \
                              --mount "type=volume,src=jenkins_home,dst=$WORKSPACE,volume-subpath=${WORKSPACE#/var/jenkins_home/},readonly" \
                              "$TRIVY_IMG" fs --timeout 15m --scanners vuln --quiet --format json "$WORKSPACE/composer.lock" > var/rapports/sca.json
                            docker run --rm -v trivy-cache:/root/.cache/ \
                              --mount "type=volume,src=jenkins_home,dst=$WORKSPACE,volume-subpath=${WORKSPACE#/var/jenkins_home/},readonly" \
                              "$TRIVY_IMG" fs --timeout 15m --scanners vuln --exit-code 1 --no-progress "$WORKSPACE/composer.lock" 2>&1 | tee var/rapports/sca.txt
                        '''
                    }
                    post {
                        always {
                            archiveArtifacts artifacts: 'var/rapports/sca.*', allowEmptyArchive: true
                        }
                    }
                }

                stage('sast') {
                    steps {
                        outil(env.SEMGREP_IMG, 'semgrep scan --config p/php --config p/owasp-top-ten --exclude .github --exclude vendor --exclude var --exclude docker/jenkins --metrics=off --error --json-output=var/rapports/sast.json .', 'var/rapports/sast.txt')
                    }
                    post {
                        always {
                            archiveArtifacts artifacts: 'var/rapports/sast.*', allowEmptyArchive: true
                        }
                    }
                }
            }
        }

        stage('test') {
            steps {
                sh 'docker build --build-arg JOUR="$(date +%F)" --target controles -t "mediconnect-ci:$GIT_COMMIT" .'
                sh 'cp .env.example .env'
                outil("mediconnect-ci:${env.GIT_COMMIT}", 'composer install --no-progress --prefer-dist --no-interaction --no-scripts')
                outil("mediconnect-ci:${env.GIT_COMMIT}", 'php vendor/bin/phpunit --testdox --log-junit var/rapports/test.xml', 'var/rapports/test.txt')
            }
            post {
                always {
                    junit allowEmptyResults: true, testResults: 'var/rapports/test.xml'
                    archiveArtifacts artifacts: 'var/rapports/test.*', allowEmptyArchive: true
                }
            }
        }

        stage('build') {
            steps {
                sh '''#!/bin/bash -ex
                    set -o pipefail
                    docker build --build-arg JOUR="$(date +%F)" --build-arg VERSION="$GIT_COMMIT" \
                      -t "mediconnect:$GIT_COMMIT" . 2>&1 | tee var/rapports/build.txt
                '''
            }
            post {
                always {
                    archiveArtifacts artifacts: 'var/rapports/build.txt', allowEmptyArchive: true
                }
            }
        }

        stage('scan') {
            steps {
                sh '''#!/bin/bash -ex
                    set -o pipefail
                    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                      "$TRIVY_IMG" image --timeout 15m --quiet --format spdx-json "mediconnect:$GIT_COMMIT" > var/rapports/sbom.json
                    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                      "$TRIVY_IMG" image --timeout 15m --quiet --scanners vuln --severity HIGH,CRITICAL \
                      --format json "mediconnect:$GIT_COMMIT" > var/rapports/scan.json
                    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                      "$TRIVY_IMG" image --timeout 15m --scanners vuln --severity HIGH,CRITICAL \
                      --no-progress "mediconnect:$GIT_COMMIT" 2>&1 | tee var/rapports/scan.txt
                    echo "=== Controle bloquant : failles qui ont un correctif ===" | tee -a var/rapports/scan.txt
                    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                      "$TRIVY_IMG" image --timeout 15m --scanners vuln --severity HIGH,CRITICAL \
                      --ignore-unfixed --exit-code 1 --no-progress "mediconnect:$GIT_COMMIT" 2>&1 | tee -a var/rapports/scan.txt
                '''
            }
            post {
                always {
                    archiveArtifacts artifacts: 'var/rapports/scan.*, var/rapports/sbom.json', allowEmptyArchive: true
                }
            }
        }

        stage('deploy') {
            steps {
                withCredentials([usernamePassword(credentialsId: 'ghcr', usernameVariable: 'GHCR_USER', passwordVariable: 'GHCR_TOKEN')]) {
                    sh '''#!/bin/bash -e
                        set -o pipefail
                        export DOCKER_CONFIG="$(mktemp -d)"
                        trap 'rm -rf "${DOCKER_CONFIG:?}"' EXIT
                        echo "$GHCR_TOKEN" | docker login ghcr.io -u "$GHCR_USER" --password-stdin
                        docker tag "mediconnect:$GIT_COMMIT" "$REGISTRE:$GIT_COMMIT"
                        docker push "$REGISTRE:$GIT_COMMIT" 2>&1 | tee var/rapports/deploy.txt
                        docker rmi "$REGISTRE:$GIT_COMMIT"
                        docker pull "$REGISTRE:$GIT_COMMIT" 2>&1 | tee -a var/rapports/deploy.txt
                    '''
                }
                sh '''#!/bin/bash -ex
                    set -o pipefail
                    bash docker/scripts/cd-backup-prod.sh > var/sauvegarde
                    bash docker/scripts/cd-prod-deploy.sh "$REGISTRE:$GIT_COMMIT" "$(cat var/sauvegarde)" 2>&1 | tee -a var/rapports/deploy.txt
                '''
            }
            post {
                always {
                    archiveArtifacts artifacts: 'var/rapports/deploy.txt', allowEmptyArchive: true
                }
            }
        }

        stage('dast') {
            steps {
                sh '''#!/bin/bash -ex
                    set -o pipefail
                    bash docker/scripts/cd-dast.sh "https://$DOMAINE" var/rapports/dast.html 2>&1 | tee var/rapports/dast.txt
                '''
            }
            post {
                always {
                    archiveArtifacts artifacts: 'var/rapports/dast.*', allowEmptyArchive: true
                }
                failure {
                    sh 'bash docker/scripts/cd-rollback.sh mediconnect:precedente "$(cat var/sauvegarde)"'
                }
            }
        }
    }
}
