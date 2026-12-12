// The fake GitHub and AI servers of the end-to-end stack (compose.e2e.yaml, PD-213): no journey
// reaches the network. It answers only what the Suggestions adapters call:
//   GitHub (SUGGESTIONS_GITHUB_API_URL): open, edit and read an issue, and the issue search.
//   Transcription AI (TRANSCRIPTION_AI_BASE_URL): POST /v1/audio/transcriptions.
//   Issue AI (ISSUE_AI_BASE_URL): POST /v1/chat/completions, answering the JSON schema it is sent;
//   a suggestion with the marker #falla-la-ia fails its first 4 calls (E27).
//   Receipt AI (RECEIPT_AI_BASE_URL): POST /v1/chat/completions with the "receipt" schema (E28, PD-241).
// Issues live in memory, so they last as long as the container. No dependencies: plain Node.
import { createHash } from "node:crypto";
import { createServer } from "node:http";

const PORT = 8080;
const REPOSITORY_URL = "https://github.com/e2e/jolo-market/issues";
const SEARCH_LABELS_PREFIX = "label:";

/** A closed issue opened "by hand" on GitHub, before any suggestion was sent from the app. */
const issues = [
    {
        number: 1,
        title: "Sugerencia abierta a mano en GitHub",
        body: "Abierta directamente en GitHub.",
        labels: [{ name: "bug" }],
        state: "closed",
        created_at: "2026-01-15T10:00:00Z",
        html_url: `${REPOSITORY_URL}/1`,
    },
];

function send(response, status, body) {
    response.writeHead(status, { "Content-Type": "application/json" });
    response.end(body === undefined ? "" : JSON.stringify(body));
}

async function readBody(request) {
    const chunks = [];
    for await (const chunk of request) {
        chunks.push(chunk);
    }
    return Buffer.concat(chunks);
}

async function readJson(request) {
    const raw = (await readBody(request)).toString("utf8");
    return raw === "" ? {} : JSON.parse(raw);
}

function labelsOf(names) {
    return Array.isArray(names)
        ? names.map((name) => ({ name: String(name) }))
        : [];
}

function openIssue({ title, body, labels }) {
    const number = Math.max(0, ...issues.map((issue) => issue.number)) + 1;
    const issue = {
        number,
        title: String(title),
        body: String(body ?? ""),
        labels: labelsOf(labels),
        state: "open",
        created_at: new Date().toISOString(),
        html_url: `${REPOSITORY_URL}/${number}`,
    };
    issues.push(issue);
    return issue;
}

/** `repo:o/r is:issue state:open label:a,b,c`, newest first, `per_page` per `page`. */
function search(url) {
    const terms = (url.searchParams.get("q") ?? "").split(/\s+/);
    const state = terms
        .find((term) => term.startsWith("state:"))
        ?.slice("state:".length);
    const labels = (
        terms.find((term) => term.startsWith(SEARCH_LABELS_PREFIX)) ??
        SEARCH_LABELS_PREFIX
    )
        .slice(SEARCH_LABELS_PREFIX.length)
        .split(",")
        .filter((label) => label !== "");
    const perPage = Number(url.searchParams.get("per_page") ?? 30);
    const page = Number(url.searchParams.get("page") ?? 1);
    const matching = issues
        .filter((issue) => state === undefined || issue.state === state)
        .filter(
            (issue) =>
                labels.length === 0 ||
                issue.labels.some((label) => labels.includes(label.name)),
        )
        .sort(
            (a, b) =>
                b.created_at.localeCompare(a.created_at) || b.number - a.number,
        );
    return {
        total_count: matching.length,
        incomplete_results: false,
        items: matching.slice((page - 1) * perPage, page * perPage),
    };
}

/**
 * A suggestion whose text has this marker makes the issue AI fail its first FAILURES_BEFORE_ANSWER
 * calls, so the worker's first try and its 3 retries fail and the suggestion can be retried by
 * hand, which then gets an answer (E27, PD-224, PD-226).
 */
const FAILING_MARKER = "#falla-la-ia";
const FAILURES_BEFORE_ANSWER = 4;
const failures = new Map();

/** True while a request with the failing marker still has to fail. */
function failsThisTime(requestBody) {
    const prompt = JSON.stringify(requestBody?.messages ?? []);
    if (!prompt.includes(FAILING_MARKER)) {
        return false;
    }
    const failed = failures.get(prompt) ?? 0;
    failures.set(prompt, failed + 1);
    return failed < FAILURES_BEFORE_ANSWER;
}

/** Fills the schema the issue AI is sent: its first type, a fixed title, empty answers. */
function issueAnswer(requestBody) {
    const schema =
        requestBody?.response_format?.json_schema?.schema?.properties ?? {};
    const answers = {};
    for (const [id, field] of Object.entries(
        schema.answers?.properties ?? {},
    )) {
        answers[id] = field.type === "array" ? [] : null;
    }
    const content = {
        type: schema.type?.enum?.[0] ?? "feature",
        title: "Sugerencia reescrita por la IA de pruebas",
        answers,
    };
    return {
        choices: [
            {
                index: 0,
                message: {
                    role: "assistant",
                    content: JSON.stringify(content),
                },
            },
        ],
    };
}

/**
 * The receipt AI (E28, PD-240, PD-241). It sees only the photo and the supermarket name. Every Mercadona reading
 * fails, so those receipts are read by the OCR as without an AI (the receipt journey of E10.37 uploads the same
 * photo twice). For any other supermarket the first reading of each photo fails, so the upload is read by the OCR,
 * and the next ones get CANNED_RECEIPT, which adds up (PD-153), so a re-read replaces the draft. The canned answer
 * takes CANNED_DELAY_MS, so a journey sees the receipt being read before it is read.
 */
const ALWAYS_FAILING_SUPERMARKET = "Supermarket: Mercadona.";
const CANNED_RECEIPT = {
    date: "2026-11-23",
    totalCents: 1000,
    lines: [
        { kind: "product", text: "PAN DE MOLDE E2E", unit: "units", quantity: 2, amountCents: 300 },
        { kind: "product", text: "LECHE ENTERA E2E", unit: "units", quantity: 6, amountCents: 750 },
        { kind: "discount", text: "DTO LECHE E2E", unit: null, quantity: null, amountCents: 50 },
    ],
};
const CANNED_DELAY_MS = 2000;
const readPhotos = new Set();

function isReceiptReading(requestBody) {
    return requestBody?.response_format?.json_schema?.name === "receipt";
}

/** The answer to a receipt reading, or null when this reading fails. */
function receiptAnswer(requestBody) {
    const parts = requestBody?.messages?.find((message) => message.role === "user")?.content ?? [];
    const supermarket = parts.find((part) => part.type === "text")?.text ?? "";
    const photo = parts.find((part) => part.type === "image_url")?.image_url?.url ?? "";
    if (supermarket === ALWAYS_FAILING_SUPERMARKET) {
        return null;
    }
    const key = createHash("sha256").update(`${supermarket}\n${photo}`).digest("hex");
    if (!readPhotos.has(key)) {
        readPhotos.add(key);
        return null;
    }
    return {
        choices: [
            {
                index: 0,
                message: { role: "assistant", content: JSON.stringify(CANNED_RECEIPT) },
            },
        ],
    };
}

const issuePath = /^\/repos\/[^/]+\/[^/]+\/issues\/(\d+)$/;
const issuesPath = /^\/repos\/[^/]+\/[^/]+\/issues$/;

const server = createServer(async (request, response) => {
    try {
        const url = new URL(
            request.url ?? "/",
            `http://${request.headers.host ?? "localhost"}`,
        );
        const method = request.method ?? "GET";
        const single = issuePath.exec(url.pathname);

        if (method === "GET" && url.pathname === "/health") {
            return send(response, 200, { status: "ok" });
        }
        if (method === "POST" && issuesPath.test(url.pathname)) {
            return send(response, 201, openIssue(await readJson(request)));
        }
        if (single !== null && (method === "GET" || method === "PATCH")) {
            const issue = issues.find(
                (candidate) => candidate.number === Number(single[1]),
            );
            if (issue === undefined) {
                return send(response, 404, { message: "Not Found" });
            }
            if (method === "PATCH") {
                const changes = await readJson(request);
                issue.title = changes.title ?? issue.title;
                issue.body = changes.body ?? issue.body;
                issue.labels =
                    changes.labels === undefined
                        ? issue.labels
                        : labelsOf(changes.labels);
            }
            return send(response, 200, issue);
        }
        if (method === "GET" && url.pathname === "/search/issues") {
            return send(response, 200, search(url));
        }
        if (method === "POST" && url.pathname === "/v1/audio/transcriptions") {
            // The audio is read and dropped, like the real servers must (PD-204).
            await readBody(request);
            return send(response, 200, {
                text: "Transcripción de la nota de voz de prueba",
            });
        }
        if (method === "POST" && url.pathname === "/v1/chat/completions") {
            const body = await readJson(request);
            if (isReceiptReading(body)) {
                const answer = receiptAnswer(body);
                if (answer === null) {
                    return send(response, 500, { error: { message: "Fake receipt AI failure" } });
                }
                await new Promise((resolve) => setTimeout(resolve, CANNED_DELAY_MS));
                return send(response, 200, answer);
            }
            if (failsThisTime(body)) {
                return send(response, 500, { error: { message: "Fake issue AI failure" } });
            }
            return send(response, 200, issueAnswer(body));
        }
        return send(response, 404, { message: "Not Found" });
    } catch (error) {
        console.error(error);
        return send(response, 500, { message: "Fake service error" });
    }
});

server.listen(PORT, () => {
    console.log(`Fake GitHub and AI services listening on ${String(PORT)}`);
});
