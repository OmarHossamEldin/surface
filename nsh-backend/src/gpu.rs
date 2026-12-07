//! Rust hosts can register native NSH GPU factories before creating the UI.
use nsh_core::gpu::GpuSource;
use std::{
    collections::HashMap,
    sync::{OnceLock, RwLock},
};

fn sources() -> &'static RwLock<HashMap<String, GpuSource>> {
    static SOURCES: OnceLock<RwLock<HashMap<String, GpuSource>>> = OnceLock::new();
    SOURCES.get_or_init(|| RwLock::new(HashMap::new()))
}

pub fn register_gpu_renderer(name: impl Into<String>, source: GpuSource) {
    sources()
        .write()
        .expect("GPU registry")
        .insert(name.into(), source);
}

pub(crate) fn source(name: &str) -> Option<GpuSource> {
    sources().read().expect("GPU registry").get(name).cloned()
}
