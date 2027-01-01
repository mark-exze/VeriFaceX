export const initialOccupancyState = (summary) => ({
    currentOccupancy: Number(summary.current_occupancy ?? 0),
    hasOccupancyData: Boolean(summary.has_occupancy_data),
    totalEntries: Number(summary.total_entries ?? 0),
    totalExits: Number(summary.total_exits ?? 0),
});

export const applyConfirmedEvent = (state, payload) => ({
    ...state,
    currentOccupancy: Number(payload.current_occupancy),
    hasOccupancyData: true,
    totalEntries: payload.total_entries === undefined ? state.totalEntries + (payload.direction === 'IN' ? 1 : 0) : Number(payload.total_entries),
    totalExits: payload.total_exits === undefined ? state.totalExits + (payload.direction === 'OUT' ? 1 : 0) : Number(payload.total_exits),
});
