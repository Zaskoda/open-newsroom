# Bluesky listener for the newsroom: reads the public Jetstream firehose, writes a compact trends.json every minute.
FROM python:3.12-slim
RUN pip install --no-cache-dir websockets
COPY listen.py /app/listen.py
CMD ["python3", "-u", "/app/listen.py"]
