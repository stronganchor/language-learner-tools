// Only a typed lock refusal guarantees that the write never ran. A lost
// response, other 503s and incomplete reads must not replay a mutation.
window.llToolsStudyMutationRetryDelay = function (xhr, attempts) {
    const data = xhr?.responseJSON?.data;
    if (attempts >= 4 || xhr?.status !== 503 || data?.retryable !== true
        || data.code !== 'user_data_mutation_lock_unavailable') {
        return 0;
    }
    const seconds = Math.max(1, Number(data.retry_after) || 1);
    return seconds <= 5 ? seconds * 1000 : 0;
};
