window.candleTimeline = function (candles, timeframe) {
    const match = /^(\d+)([mhdw])$/.exec(timeframe);
    if (!match || !candles.length) return candles;
    const duration = Number(match[1]) * {m: 60, h: 3600, d: 86400, w: 604800}[match[2]];
    const timeline = [];
    candles.forEach((candle, index) => {
        const previous = candles[index - 1];
        if (previous && (candle.time - previous.time) / duration <= 50000) {
            for (let time = previous.time + duration; time < candle.time; time += duration) timeline.push({time});
        }
        timeline.push(candle);
    });
    return timeline;
};
