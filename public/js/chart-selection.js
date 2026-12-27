(function (root) {
    function selectChartCandidate(candidates) {
        const valid = candidates.filter(candidate => Number.isFinite(candidate.area) && candidate.area > 0);
        if (!valid.length) return null;
        const smallest = Math.min(...valid.map(candidate => candidate.area));
        return valid.filter(candidate => smallest >= candidate.area * 0.9)
            .sort((first, second) => Number(second.updatedAt || 0) - Number(first.updatedAt || 0)
                || String(first.key).localeCompare(String(second.key)))[0];
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = selectChartCandidate;
    if (root) root.selectChartCandidate = selectChartCandidate;
})(typeof window === 'undefined' ? null : window);
