# AI assistance

lo-cms works fully without AI. When an administrator connects a language model, lo-cms can propose translations, drafts and checks; a person always reviews, edits and saves. A model never reads the database: it sees only what lo-cms sends for the task at hand, and its answer reaches a record only when a person saves it.

**Until a connection is set, lo-cms sends nothing anywhere.**

## Connections {#connections}

Administration › **AI assistance**. A **connection** is a provider with its endpoint, API key and default model. Up to four can be set:

- **Anthropic** (Claude models): leave the endpoint blank; the default model is Claude Opus.
- **OpenAI-compatible**: any service with the OpenAI chat completions interface, such as OpenRouter or a model run on your own server; give its endpoint, such as `https://openrouter.ai/api/v1`.

API keys are stored encrypted. Fields left blank fall back to the server's environment variables (`AI_CONNECTION_1_TYPE` and so on), which suits installations configured by their host.

## Tasks {#tasks}

Each **category** of task uses one connection, with an optional model override and limits (timeout, maximum output tokens, maximum characters sent):

| Category | Used for |
|---|---|
| **Translation** | Translating content and keeping languages in step |
| **Drafting** | Proposing learning objects, activities, exam items, course texts, a branch of the hierarchy |
| **Analysis** | Checking competency statements, reuse, alignment; drafting a competency table's rows and a qualification process |
| **Assistant** | [The assistant](the-assistant): questions about the content and the manual, answered with read-only tools |

A category set to **Off** is not offered anywhere.

## What may be sent {#sending}

**Content that may be sent** decides, per category, which kinds of records may be sent to a model. Until an administrator decides, everything except exams may be sent, so exam questions never leave the server by accident.

## The run log {#run-log}

**Run log** records every call: when, who, the task, the model, tokens in and out, how long it took, and the outcome (done, error, refused, or off when no model was connected). It records no content. Use it to follow costs and to see why a suggestion did not arrive.

On the server, `bin/cake ai check` sends a tiny request through each category and reports which model answered.
