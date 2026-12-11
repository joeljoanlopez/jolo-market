# AI answers (E25.11)

Answers in the shape of the OpenAI-compatible API that `OpenAiCompatibleIssueWriter` and `OpenAiCompatibleTranscriber`
call (PD-206). They are written by hand in that shape, as Ollama and the OpenAI-compatible Whisper servers answer, because
no AI server is reachable from the tests:

- `chat-completion-bug.json`: `POST /chat/completions` with `response_format` `json_schema`; `choices[0].message.content`
  holds the issue JSON as a string.
- `transcription.json`: `POST /audio/transcriptions` with the default `response_format` (`json`).
