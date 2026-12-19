#!/usr/bin/env sh
set -eu

bootstrap="${KAFKA_BOOTSTRAP:-kafka:9092}"

/opt/kafka/bin/kafka-topics.sh --bootstrap-server "$bootstrap" --create --if-not-exists \
    --topic mt5.trade-events --partitions 6 --replication-factor 1

/opt/kafka/bin/kafka-topics.sh --bootstrap-server "$bootstrap" --create --if-not-exists \
    --topic mt5.trade-events.retry.1 --partitions 6 --replication-factor 1

/opt/kafka/bin/kafka-topics.sh --bootstrap-server "$bootstrap" --create --if-not-exists \
    --topic mt5.trade-events.retry.2 --partitions 6 --replication-factor 1

/opt/kafka/bin/kafka-topics.sh --bootstrap-server "$bootstrap" --create --if-not-exists \
    --topic mt5.trade-events.retry.3 --partitions 6 --replication-factor 1

/opt/kafka/bin/kafka-topics.sh --bootstrap-server "$bootstrap" --create --if-not-exists \
    --topic mt5.trade-events.retry.4 --partitions 6 --replication-factor 1

/opt/kafka/bin/kafka-topics.sh --bootstrap-server "$bootstrap" --create --if-not-exists \
    --topic mt5.trade-events.dlq --partitions 3 --replication-factor 1
