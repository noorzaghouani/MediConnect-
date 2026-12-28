def outil(String image, String commande) {
    sh """#!/bin/bash -ex
        docker run --rm --user "\$(id -u):\$(id -g)" \\
          -e HOME=/tmp -e COMPOSER_HOME=/tmp -e COMPOSER_CACHE_DIR="\$WORKSPACE/var/composer-cache" \\
          --mount "\$MONTAGE" -w "\$WORKSPACE" ${image} ${commande}
    """
}

def garder(String nom) {
    archiveArtifacts artifacts: "var/rapports/${nom}.*", allowEmptyArchive: true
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
                    env.IMAGE = "mediconnect:${env.GIT_COMMIT}"
                    env.IMAGE_CI = "mediconnect-ci:${env.GIT_COMMIT}"
                    env.IMAGE_DISTANTE = "${env.REGISTRE}:${env.GIT_COMMIT}"
                    env.MONTAGE = "type=volume,src=jenkins_home,dst=${env.WORKSPACE},volume-subpath=${env.WORKSPACE.replace('/var/jenkins_home/', '')}"
                }
                sh '''
                    git clean -ffdxq -e /vendor -e /var/composer-cache
                    mkdir -p var/rapports
                    git log -1 --format='{"commit":"%H","date":"%cI","message":"%f"}' > var/rapports/checkout.json
                '''
            }
            post { always { garder('checkout') } }
        }

        stage('security') {
            parallel {
                stage('gitleaks') {
                    steps {
                        outil(env.GITLEAKS_IMG, 'git --redact --verbose --no-color --no-banner --exit-code 1 --report-format json --report-path var/rapports/gitleaks.json .')
                    }
                    post { always { garder('gitleaks') } }
                }

                stage('sca') {
                    steps {
                        sh '''#!/bin/bash -ex
                            analyser() {
                                docker run --rm -v trivy-cache:/root/.cache/ --mount "$MONTAGE,readonly" \
                                  "$TRIVY_IMG" fs --timeout 15m --scanners vuln "$@" "$WORKSPACE/composer.lock"
                            }
                            analyser --quiet --format json > var/rapports/sca.json
                            analyser --exit-code 1 --no-progress
                        '''
                    }
                    post { always { garder('sca') } }
                }

                stage('sast') {
                    steps {
                        outil(env.SEMGREP_IMG, 'semgrep scan --config p/php --config p/owasp-top-ten --exclude .github --exclude vendor --exclude var --exclude docker/jenkins --metrics=off --error --json-output=var/rapports/sast.json .')
                    }
                    post { always { garder('sast') } }
                }
            }
        }

        stage('test') {
            steps {
                sh 'docker build --build-arg JOUR="$(date +%F)" --target controles -t "$IMAGE_CI" .'
                sh 'cp .env.example .env'
                outil(env.IMAGE_CI, 'composer install --no-progress --prefer-dist --no-interaction --no-scripts')
                outil(env.IMAGE_CI, 'php vendor/bin/phpunit --testdox --log-junit var/rapports/test.xml')
            }
            post {
                always {
                    junit allowEmptyResults: true, testResults: 'var/rapports/test.xml'
                    garder('test')
                }
            }
        }

        stage('build') {
            steps {
                sh '''#!/bin/bash -ex
                    docker build --build-arg JOUR="$(date +%F)" --build-arg VERSION="$GIT_COMMIT" -t "$IMAGE" .
                    docker image inspect --format '{"tags":{{json .RepoTags}},"id":"{{.Id}}","octets":{{.Size}},"date":"{{.Created}}"}' \
                      "$IMAGE" > var/rapports/build.json
                '''
            }
            post { always { garder('build') } }
        }

        stage('scan') {
            steps {
                sh '''#!/bin/bash -ex
                    analyser() {
                        docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v trivy-cache:/root/.cache/ \
                          "$TRIVY_IMG" image --timeout 15m "$@" "$IMAGE"
                    }
                    graves="--scanners vuln --severity HIGH,CRITICAL"
                    analyser --quiet --format spdx-json > var/rapports/sbom.json
                    analyser --quiet $graves --format json > var/rapports/scan.json
                    analyser $graves --ignore-unfixed --exit-code 1 --no-progress
                '''
            }
            post {
                always {
                    garder('sbom')
                    garder('scan')
                }
            }
        }

        stage('deploy') {
            steps {
                withCredentials([usernamePassword(credentialsId: 'ghcr', usernameVariable: 'GHCR_USER', passwordVariable: 'GHCR_TOKEN')]) {
                    sh '''#!/bin/bash -e
                        export DOCKER_CONFIG="$(mktemp -d)"
                        trap 'rm -rf "${DOCKER_CONFIG:?}"' EXIT
                        echo "$GHCR_TOKEN" | docker login ghcr.io -u "$GHCR_USER" --password-stdin
                        docker tag "$IMAGE" "$IMAGE_DISTANTE"
                        docker push "$IMAGE_DISTANTE"
                        docker rmi "$IMAGE_DISTANTE"
                        docker pull "$IMAGE_DISTANTE"
                    '''
                }
                sh '''#!/bin/bash -ex
                    bash docker/scripts/cd-backup-prod.sh > var/sauvegarde
                    bash docker/scripts/cd-prod-deploy.sh "$IMAGE_DISTANTE" "$(cat var/sauvegarde)"
                '''
            }
            post {
                always {
                    sh '''
                        docker ps --filter label=com.docker.compose.project=mediconnect- \
                          --format '{"conteneur":"{{.Names}}","image":"{{.Image}}","etat":"{{.Status}}"}' \
                          | paste -sd, - | sed 's/.*/[&]/' > var/rapports/deploy.json
                    '''
                    garder('deploy')
                }
            }
        }

        stage('dast') {
            steps {
                sh 'bash docker/scripts/cd-dast.sh "https://$DOMAINE" var/rapports/dast.html'
            }
            post {
                always { garder('dast') }
                failure {
                    sh 'bash docker/scripts/cd-rollback.sh mediconnect:precedente "$(cat var/sauvegarde)"'
                }
            }
        }
    }
}
