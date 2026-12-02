"""The steps of the pipeline (README-tudomany.md, README-muhely.md): every kind of job is a Step.

A step may follow another one: when a job of `after` is done with a result in `needs`, the jobs of the step are
queued for the same image in the same transaction, one per object `targets()` gives (or one without an object). So
plate solving → galaxy morphology, and a later topic (transients, photometry) is one more Step here.
"""

import time
from dataclasses import dataclass
from typing import Callable, List, Optional, Tuple

from . import fitsjob, galaxy
from .db import Db, Job
from .platesolve import Interrupted, solve


@dataclass
class Context:
    db: Db
    beat: Callable[[], None]  # heartbeat while it works
    stopping: Callable[[], bool]  # the worker is stopping
    image_file: Callable[[str], str]  # images.path → file
    lines: List[str]  # the output of the job


class Step:
    kind: str = ""
    after: Optional[str] = None
    needs: Tuple[str, ...] = ()

    def run(self, ctx: Context, job: Job) -> str:
        """:return: the result of the job (science.jobs.result)"""
        raise NotImplementedError

    def targets(self, db: Db, image_id: int) -> List[Optional[int]]:
        """the objects of the image to queue a job for, None for a job of the whole image"""
        return [None]


def check_image(ctx: Context, job: Job):
    """:return: the image row, or None if the job is to be skipped (the reason is in the output)"""
    image = ctx.db.image(job.image_id) if job.image_id else None
    if image is None:
        ctx.lines.append("the image is not in the database any more")
        return None
    if image.observation_deleted:
        ctx.lines.append(f"observation {image.observe_id} is deleted")
        return None
    return image


class PlateSolve(Step):
    kind = "plate_solve"

    def run(self, ctx: Context, job: Job) -> str:
        image = check_image(ctx, job)
        if image is None:
            return "skipped"

        hint = ctx.db.hint(image.observe_id)
        ctx.lines.append(f"observation {image.observe_id} ({image.type}), identified object: "
                         + (f"{hint.name} ({hint.ra:.4f} {hint.dec:+.4f})" if hint else "none"))

        started = time.monotonic()
        # solve() writes its output into the lines, so it is kept also when it is interrupted or crashes
        outcome = solve(ctx.image_file(image.path), hint, ctx.beat, ctx.stopping, ctx.lines)
        ctx.db.save_plate_solution(job, outcome, PlateSolve.solver_version,
                                   int((time.monotonic() - started) * 1000))
        return outcome.status

    solver_version = "unknown"


class GalaxyMorphology(Step):
    kind = galaxy.MODULE
    after = PlateSolve.kind
    needs = ("solved",)

    def targets(self, db: Db, image_id: int) -> List[Optional[int]]:
        return db.galaxy_targets(image_id)

    def run(self, ctx: Context, job: Job) -> str:
        image = check_image(ctx, job)
        if image is None:
            return "skipped"
        solution = ctx.db.plate_solution(job.image_id)
        target = ctx.db.galaxy(job.sky_object_id) if job.sky_object_id else None
        if solution is None or target is None:
            ctx.lines.append("no plate solution" if solution is None else "no object")
            return "skipped"

        # the catalogued galaxies around it, the ones touching it are split off
        radius = max(target.size or 1, 1) * 2 / 60 + 0.05
        neighbors = ctx.db.galaxies_near(target.ra, target.dec, radius, target.sky_object_id)
        ctx.lines.append(f"{target.name} on image {job.image_id}, {len(neighbors)} galaxies around it")

        started = time.monotonic()
        try:
            result = galaxy.measure(ctx.image_file(image.path), solution["wcs"], target, neighbors, ctx.lines,
                                    ctx.beat, ctx.stopping)
        except galaxy.Interrupted:
            raise Interrupted()
        duration = int((time.monotonic() - started) * 1000)

        if result.status == "outside":
            # in the circle of the field but not on the image: nothing to show
            ctx.lines.append(result.message)
            ctx.db.delete_analysis(galaxy.MODULE, job.image_id, job.sky_object_id)
            return "skipped"

        if result.message:
            ctx.lines.append(result.message)
        ctx.db.save_analysis(galaxy.MODULE, job, result, galaxy.VERSION, duration)
        return result.status


class FitsFile(Step):
    """an uploaded FITS file of Műhely / Változócsillagok, everything in one job (the file is deleted after it)"""
    kind = "fits_file"

    def run(self, ctx: Context, job: Job) -> str:
        return fitsjob.process(ctx, job)


STEPS = {step.kind: step for step in (PlateSolve(), GalaxyMorphology(), FitsFile())}


def follow_ups(db: Db, job: Job, result: str) -> List[Tuple[str, Optional[int]]]:
    """the jobs to queue after a job is done"""
    jobs = []
    for step in STEPS.values():
        if step.after == job.kind and result in step.needs and job.image_id:
            jobs += [(step.kind, target) for target in step.targets(db, job.image_id)]
    return jobs
